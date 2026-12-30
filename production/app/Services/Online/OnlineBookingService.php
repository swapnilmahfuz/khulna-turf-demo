<?php

namespace App\Services\Online;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\Booking\BookingService;
use App\Services\Booking\HoldService;
use App\Services\Booking\SlotService;
use App\Services\PriceService;
use App\Services\Settings;
use App\Services\Sms\SmsOutbox;
use App\Services\Sms\SmsTexts;
use App\Services\Watch\WatchCredentials;
use App\Support\BookingCode;
use App\Support\BusinessClock;
use App\Support\Phone;
use App\Support\Retry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Booking from the public site (R37). Nothing is held while the customer looks and fills the form.
 * Pressing Pay holds the slot for a few minutes (the same primary-key lock as every other hold) and sends the customer to the gateway.
 * A booking exists ONLY after the server has asked the gateway and the gateway confirmed the amount. The callback page is never trusted.
 */
class OnlineBookingService
{
    /** R77: one customer may keep up to 3 payment windows open at the same time (to try another slot without waiting), and every start is counted per hour. */
    public const MAX_OPEN_PER_MOBILE = 3;

    public const MAX_OPEN_PER_IP = 6;      // phone networks share one address between many people, so this is wider than the mobile limit

    public const MAX_STARTED_PER_HOUR_MOBILE = 6;

    public const MAX_STARTED_PER_HOUR_IP = 12;

    public function __construct(
        private PaymentGateway $gateway,
        private HoldService $holds,
        private SlotService $slots,
        private PriceService $prices,
        private Settings $settings,
        private BusinessClock $clock,
        private BookingService $bookings,
        private SmsOutbox $sms,
        private SmsTexts $texts,
        private WatchCredentials $watch,
        private Audit $audit,
    ) {}

    // ---------------- what the public page may offer ----------------

    public function systemUser(): User
    {
        return User::query()->where('is_system', true)->orderBy('id')->firstOrFail();
    }

    /** @return array{open:bool,reason:?string} */
    public function availability(): array
    {
        if (! $this->settings->get('online_booking_enabled') || PaymentSettings::driver() === 'none' || ! $this->gateway->configured()) {
            return ['open' => false, 'reason' => $this->closedMessage()];
        }

        return ['open' => true, 'reason' => null];
    }

    public const CLOSED_MAX = 400;

    /** R79: what a customer reads when online booking is off (switched off, or the payment service is not ready): the Owner's own text, or the standard one with the turf's phone number. */
    public function closedMessage(): string
    {
        $own = trim((string) $this->settings->get('online_closed_message'));
        if ($own !== '') {
            return mb_substr($own, 0, self::CLOSED_MAX);
        }
        $phone = trim((string) $this->settings->get('contact_phone'));

        return 'Online booking is temporarily off. '.($phone !== '' ? "Please call {$phone} and book your slot." : 'Please call the turf and book your slot.');
    }

    /** @return array{date:string,slot_no:int,start:string,end:string,price:int,min:int,hot:bool} */
    public function quote(string $date, int $slot): array
    {
        $row = collect($this->slots->forDate($date))->firstWhere('slot_no', $slot);
        if ($row === null) {
            throw BookingException::invalid('Choose a valid slot.');
        }
        $today = $this->clock->today();
        $max = $this->clock->addDays($today, (int) $this->settings->get('public_slots_days'));
        if ($date < $today || $date > $max) {
            throw BookingException::dateOutOfRange((int) $this->settings->get('public_slots_days'));
        }
        if ($row['ended']) {
            throw BookingException::pastSlot();
        }
        if ($row['status'] === 'hold') {
            throw new BookingException('SLOT_HELD', 'Someone is paying for this slot right now. If they do not finish, it opens again in a few minutes.', 409);
        }
        if ($row['status'] !== 'available') {
            throw BookingException::slotTaken();
        }
        $min = min($row['price'], max(1, (int) $this->settings->get('online_min_advance')));   // "price" is what the customer pays: after an offer (R80)

        return ['date' => $date, 'slot_no' => $slot, 'start' => $row['start'], 'end' => $row['end'], 'price' => $row['price'], 'list_price' => $row['list_price'], 'offer' => $row['offer'], 'offer_name' => $row['offer_name'], 'min' => $min, 'hot' => (bool) $row['hot']];
    }

    // ---------------- Pay pressed ----------------

    /**
     * @param  array{date:string,slot:int|string,name:string,mobile:string,amount:int|string}  $in
     * @param  array<int,string>  $ownTokens  the open payments this browser already holds (its cookie)
     * @return array{token:string,redirect_url:string,resumed:bool}
     */
    public function start(array $in, string $ip, array $ownTokens = []): array
    {
        $a = $this->availability();
        if (! $a['open']) {
            throw new BookingException('ONLINE_CLOSED', (string) $a['reason'], 503);
        }
        $name = trim((string) ($in['name'] ?? ''));
        $mobile = Phone::normalize((string) ($in['mobile'] ?? '')) ?? '';
        if ($name === '' || mb_strlen($name) > 100) {
            throw BookingException::invalid('Enter your name (up to 100 characters).');
        }
        if (! preg_match('/^01[3-9]\d{8}$/', $mobile)) {
            throw BookingException::invalid('Enter a valid mobile number (01XXXXXXXXX or +8801XXXXXXXXX).');
        }
        $slot = (int) ($in['slot'] ?? 0);
        // R77: the same customer pressing Pay again for the slot he is already paying for (Back button, a double tap, a reload) goes back to THAT payment:
        // no second hold, no second payment. Only this browser's own payment, or the same mobile from the same address, counts as "the same customer".
        $again = $this->openFor((string) ($in['date'] ?? ''), $slot, $mobile, $ip, $ownTokens);
        if ($again !== null && $again->redirect_url !== null && $again->redirect_url !== '') {
            return ['token' => $again->token, 'redirect_url' => $again->redirect_url, 'resumed' => true];
        }
        $q = $this->quote((string) ($in['date'] ?? ''), $slot);
        if (! preg_match('/^\d{1,7}$/', (string) ($in['amount'] ?? '')) || (int) $in['amount'] < $q['min'] || (int) $in['amount'] > $q['price']) {
            throw BookingException::invalid("Pay at least ৳{$q['min']} and at most ৳{$q['price']}.");
        }
        $amount = (int) $in['amount'];
        $this->guard($mobile, $ip, $ownTokens);

        $minutes = max(1, (int) $this->settings->get('online_hold_minutes'));
        $hold = $this->holds->createForOnline($q['date'], $slot, $minutes);   // throws SLOT_TAKEN when somebody else is first
        $token = Str::random(40);
        // EPS wants a unique number of at least 10 digits (its guide); the other gateways keep the KT… form.
        $tran = $this->gateway->name() === 'eps'
            ? now()->format('ymdHis').str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT)
            : 'KT'.now()->format('ymdHis').strtoupper(Str::random(6));
        try {
            $id = DB::table('online_checkouts')->insertGetId([
                'turf_id' => Turf::main()->id, 'token' => $token, 'ticket_token' => Str::random(40), 'request_key' => (string) Str::uuid(), 'tran_id' => $tran, 'status' => 'pending',
                'slot_date' => $q['date'], 'slot_no' => $slot, 'customer_name' => $name, 'customer_mobile' => $mobile, 'client_ip' => mb_substr($ip, 0, 45),
                'total' => $q['price'], 'offer_amount' => $q['offer'], 'offer_name' => $q['offer_name'], 'amount' => $amount, 'slot_hold_id' => $hold['hold_id'], 'gateway' => $this->gateway->name(), 'expires_at' => $hold['expires_at'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $g = $this->gateway->init([
                'tran_id' => $tran, 'amount' => $amount, 'name' => $name, 'mobile' => $mobile, 'token' => $token,
                'success_url' => route('pay.success', $token), 'fail_url' => route('pay.fail', $token), 'cancel_url' => route('pay.cancel', $token), 'ipn_url' => route('pay.ipn'),
            ]);
        } catch (\Throwable $e) {
            $this->holds->releaseOnline($hold['hold_id']);
            if (isset($id)) {
                DB::table('online_checkouts')->where('id', $id)->update(['status' => 'failed', 'last_error' => mb_substr($e->getMessage(), 0, 500), 'updated_at' => now()]);
            }
            throw new BookingException('GATEWAY_ERROR', 'The payment page could not be opened. Please try again in a minute.', 502);
        }
        DB::table('online_checkouts')->where('id', $id)->update(['gateway_session_key' => $g['session_key'], 'redirect_url' => mb_substr((string) $g['redirect_url'], 0, 2000), 'updated_at' => now()]);
        $this->audit->record('online.checkout', ['online_checkouts', $id], null, ['slot' => "{$q['date']} #{$slot}", 'amount' => $amount, 'total' => $q['price']], $this->systemUser());

        return ['token' => $token, 'redirect_url' => $g['redirect_url'], 'resumed' => false];
    }

    /** An open (pending, not yet expired) payment of this customer for exactly this slot, or null. */
    private function openFor(string $date, int $slot, string $mobile, string $ip, array $ownTokens): ?object
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s');

        return DB::table('online_checkouts')->where('status', 'pending')->where('expires_at', '>', $now)->where('slot_date', $date)->where('slot_no', $slot)
            ->where(fn ($q) => $q->whereIn('token', $ownTokens === [] ? ['-'] : $ownTokens)->orWhere(fn ($w) => $w->where('customer_mobile', $mobile)->where('client_ip', $ip)))
            ->orderByDesc('id')->first();
    }

    /**
     * The open payments this browser holds (the tokens in its cookie), soonest to run out first. The tokens are secrets only this browser has.
     *
     * @param  array<int,string>  $tokens
     * @return array<int,object>
     */
    public function openList(array $tokens): array
    {
        $tokens = array_values(array_filter(array_unique($tokens), fn ($t) => is_string($t) && preg_match('/^[A-Za-z0-9]{40}$/', $t) === 1));
        if ($tokens === []) {
            return [];
        }
        $now = $this->clock->now();

        return DB::table('online_checkouts')->whereIn('token', array_slice($tokens, 0, 6))->where('status', 'pending')->where('expires_at', '>', $now->format('Y-m-d H:i:s'))
            ->orderBy('expires_at')->get()->map(function ($c) use ($now) {
                $c->left = max(0, (int) $now->diffInSeconds($c->expires_at, false));
                $c->slot_date = substr((string) $c->slot_date, 0, 10);

                return $c;
            })->all();
    }

    /** Where "Continue payment" goes: the gateway page of this very payment, while it is still open. */
    public function continueUrl(object $c): ?string
    {
        $row = DB::table('online_checkouts')->where('id', $c->id)->first();
        if ($row === null || $row->status !== 'pending' || $row->expires_at <= $this->clock->now()->format('Y-m-d H:i:s') || (string) $row->redirect_url === '') {
            return null;
        }

        return (string) $row->redirect_url;
    }

    /** Up to 3 open payments per customer (R77), a wider limit per address, and a count per hour (nobody can lock up the whole day). */
    private function guard(string $mobile, string $ip, array $ownTokens = []): void
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $open = fn ($col, $val) => DB::table('online_checkouts')->where('status', 'pending')->where('expires_at', '>', $now)->where($col, $val)->count();
        $own = $ownTokens === [] ? 0 : DB::table('online_checkouts')->where('status', 'pending')->where('expires_at', '>', $now)->whereIn('token', array_slice($ownTokens, 0, 6))->count();
        if ($open('customer_mobile', $mobile) >= self::MAX_OPEN_PER_MOBILE || $own >= self::MAX_OPEN_PER_MOBILE || $open('client_ip', $ip) >= self::MAX_OPEN_PER_IP) {
            throw new BookingException('PAYMENT_OPEN', 'You already have '.self::MAX_OPEN_PER_MOBILE.' payments open. Finish or cancel one of them, or wait a few minutes, then try again.', 429);
        }
        $hour = now()->subHour();
        $started = fn ($col, $val) => DB::table('online_checkouts')->where('created_at', '>=', $hour)->where($col, $val)->count();
        if ($started('customer_mobile', $mobile) >= self::MAX_STARTED_PER_HOUR_MOBILE || $started('client_ip', $ip) >= self::MAX_STARTED_PER_HOUR_IP) {
            throw new BookingException('TOO_MANY', 'Too many tries. Please wait a while, or call the turf.', 429);
        }
    }

    // ---------------- the gateway comes back ----------------

    public function byToken(string $token): ?object
    {
        return preg_match('/^[A-Za-z0-9]{40}$/', $token) ? DB::table('online_checkouts')->where('token', $token)->first() : null;
    }

    public function byTranId(string $tran): ?object
    {
        return $tran !== '' && strlen($tran) <= 40 ? DB::table('online_checkouts')->where('tran_id', $tran)->first() : null;
    }

    /** The customer pressed Cancel, or the gateway says it failed. Never touches a payment that was already confirmed. */
    public function fail(object $c, string $why): void
    {
        $holdId = DB::transaction(function () use ($c, $why) {
            $row = DB::table('online_checkouts')->where('id', $c->id)->lockForUpdate()->first();
            if ($row->status !== 'pending') {
                return null;
            }
            DB::table('online_checkouts')->where('id', $c->id)->update(['status' => $why === 'cancelled' ? 'cancelled' : 'failed', 'updated_at' => now()]);

            return $row->slot_hold_id;
        }, 3);
        if ($holdId !== null) {
            $this->holds->releaseOnline((int) $holdId);
        }
    }

    /**
     * Ask the gateway, then book. Safe to call many times (the return page, the IPN, a refresh): the first success wins, the rest return the same booking.
     *
     * @return array{state:string,booking:?Booking} state: paid | pending | failed | refund_due
     */
    public function finalize(object $c, array $callback): array
    {
        $fresh = DB::table('online_checkouts')->where('id', $c->id)->first();
        if ($fresh->status === 'paid') {
            return ['state' => 'paid', 'booking' => Booking::find($fresh->booking_id)];
        }
        if ($fresh->status === 'refund_due') {
            return ['state' => 'refund_due', 'booking' => null];
        }
        try {
            $v = $this->gateway->validate($callback + ['session_key' => (string) $fresh->gateway_session_key], $fresh->tran_id);
        } catch (\Throwable $e) {
            DB::table('online_checkouts')->where('id', $c->id)->update(['last_error' => mb_substr($e->getMessage(), 0, 500), 'updated_at' => now()]);

            return ['state' => 'pending', 'booking' => null];   // the gateway did not answer: try again on the next callback
        }
        if (! $v['valid']) {
            DB::table('online_checkouts')->where('id', $c->id)->update(['last_error' => mb_substr($v['message'], 0, 500), 'updated_at' => now()]);

            return ['state' => $fresh->status === 'pending' ? 'pending' : 'failed', 'booking' => null];
        }

        return $this->settle($c, $v);
    }

    /**
     * The gateway has confirmed the money: make the booking (or, if that is no longer possible, a refund due). Never throws SLOT_TAKEN.
     *
     * @param  array{amount:int,val_id:?string,bank_tran_id:?string,card_type:?string}  $v
     * @return array{state:string,booking:?Booking}
     */
    private function settle(object $c, array $v): array
    {
        try {
            return Retry::onConflict(fn () => $this->complete($c->id, $v));
        } catch (BookingException $e) {
            if ($e->errorCode !== 'SLOT_TAKEN') {
                throw $e;
            }
            // somebody took the free slot in the same instant: the booking was rolled back, so the money must go back
            DB::transaction(function () use ($c, $v) {
                $row = DB::table('online_checkouts')->where('id', $c->id)->lockForUpdate()->first();
                if (! in_array($row->status, ['paid', 'refund_due'], true)) {
                    $this->refundDue($row, (int) $row->amount, 'late_slot_lost', (string) ($v['bank_tran_id'] ?: $row->tran_id), ['gateway_val_id' => $v['val_id'], 'gateway_bank_tran_id' => $v['bank_tran_id'], 'paid_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'updated_at' => now()]);
                }
            });

            return ['state' => 'refund_due', 'booking' => null];
        }
    }

    /**
     * The minute job: payments of the last 3 hours that are still not booked ("pending" or "expired") are asked at the gateway once;
     * a customer who paid but never came back to our site still gets the booking (or a refund due). Returns how many were settled.
     */
    public function reconcile(): int
    {
        $n = 0;
        $from = now()->subHours(3);
        foreach (DB::table('online_checkouts')->whereIn('status', ['pending', 'expired'])->whereNotNull('gateway_session_key')->where('gateway', $this->gateway->name())->where('created_at', '>=', $from)->orderBy('id')->limit(50)->get() as $c) {
            try {
                $v = $this->gateway->lookup((string) $c->gateway_session_key, $c->tran_id);
            } catch (\Throwable $e) {
                DB::table('online_checkouts')->where('id', $c->id)->update(['last_error' => mb_substr($e->getMessage(), 0, 500), 'updated_at' => now()]);

                continue;
            }
            if ($v !== null && $v['valid'] && $this->settle($c, $v)['state'] !== 'pending') {
                $n++;
            }
        }

        return $n;
    }

    /** @param array{amount:int,val_id:?string,bank_tran_id:?string,card_type:?string} $v */
    private function complete(int $checkoutId, array $v): array
    {
        $booking = null;
        $state = DB::transaction(function () use ($checkoutId, $v, &$booking) {
            $c = DB::table('online_checkouts')->where('id', $checkoutId)->lockForUpdate()->first();
            if ($c->status === 'paid') {
                $booking = Booking::find($c->booking_id);

                return 'paid';
            }
            if ($c->status === 'refund_due') {
                return 'refund_due';
            }
            $now = $this->clock->now();
            $ref = (string) ($v['bank_tran_id'] ?: $c->tran_id);
            $stamp = ['gateway_val_id' => $v['val_id'], 'gateway_bank_tran_id' => $v['bank_tran_id'], 'gateway_card_type' => $v['card_type'], 'paid_at' => $now->format('Y-m-d H:i:s'), 'updated_at' => now()];

            // the gateway took a different amount than we asked for: never book on it, pay it all back
            if ($v['amount'] !== (int) $c->amount) {
                $this->refundDue($c, $v['amount'], 'amount_mismatch', $ref, $stamp);

                return 'refund_due';
            }

            $date = substr((string) $c->slot_date, 0, 10);
            $slot = (int) $c->slot_no;
            $pk = ['turf_id' => $c->turf_id, 'slot_date' => $date, 'slot_no' => $slot];
            $occ = DB::table('slot_occupancies')->where($pk)->lockForUpdate()->first();
            $mine = $occ !== null && $occ->kind === 'hold' && (int) $occ->slot_hold_id === (int) $c->slot_hold_id;   // still our hold (even if its minutes ran out, nobody took the slot)
            if ($this->clock->isEnded($date, $slot, $now) || ($occ !== null && ! $mine)) {
                $this->refundDue($c, (int) $c->amount, 'late_slot_lost', $ref, $stamp);

                return 'refund_due';
            }

            $system = $this->systemUser();
            $total = (int) $c->total;
            $customerId = $this->bookings->upsertCustomer((int) $c->turf_id, $c->customer_name, $c->customer_mobile);
            $id = DB::table('bookings')->insertGetId([
                'turf_id' => $c->turf_id, 'customer_id' => $customerId, 'code' => BookingCode::next((int) $c->turf_id, $date, $slot), 'verify_token' => Str::random(32), 'request_key' => $c->request_key,
                'slot_date' => $date, 'slot_no' => $slot, 'starts_at' => $this->clock->slotStart($date, $slot)->format('Y-m-d H:i:s'), 'ends_at' => $this->clock->slotEnd($date, $slot)->format('Y-m-d H:i:s'),
                'customer_name_snapshot' => $c->customer_name, 'customer_mobile_snapshot' => $c->customer_mobile, 'day_type' => $this->clock->dayType($date), 'base_price' => $total + (int) $c->offer_amount,
                'discount_type' => 'none', 'discount_value' => 0, 'discount_amount' => 0, 'offer_amount' => (int) $c->offer_amount, 'offer_name' => $c->offer_name, 'total' => $total, 'paid_total' => (int) $c->amount, 'refunded_total' => 0,
                'status' => 'confirmed', 'source' => 'online', 'created_by' => $system->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('booking_payments')->insert([
                'booking_id' => $id, 'amount' => (int) $c->amount, 'method' => 'online', 'reference' => mb_substr($ref, 0, 100), 'kind' => 'advance', 'received_by' => $system->id,
                'received_at' => $now->format('Y-m-d H:i:s'), 'request_key' => $c->request_key, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('booking_status_history')->insert(['booking_id' => $id, 'from_status' => null, 'to_status' => 'confirmed', 'user_id' => $system->id, 'created_at' => now()]);
            if ($mine) {
                DB::table('slot_occupancies')->where($pk)->update(['kind' => 'booking', 'booking_id' => $id, 'slot_hold_id' => null, 'expires_at' => null, 'updated_at' => now()]);
                DB::table('slot_holds')->where('id', $c->slot_hold_id)->delete();
            } else {
                // the hold was cleaned up but the slot is still free: take it now (the primary key decides; a duplicate means somebody was first)
                try {
                    DB::table('slot_occupancies')->insert($pk + ['kind' => 'booking', 'booking_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
                } catch (QueryException $e) {
                    if (($e->errorInfo[1] ?? 0) !== 1062) {
                        throw $e;
                    }
                    throw new BookingException('SLOT_TAKEN', 'taken', 409);
                }
            }
            DB::table('online_checkouts')->where('id', $c->id)->update($stamp + ['status' => 'paid', 'booking_id' => $id]);

            $booking = Booking::findOrFail($id);
            $watch = $booking->due === 0 ? $this->watch->issue($booking) : null;
            $this->sms->queue("booking.confirmed:{$id}", $booking, $this->texts->confirmed($booking, $watch));
            $this->audit->record('booking.create', $booking, null, ['code' => $booking->code, 'total' => $booking->total, 'paid' => (int) $c->amount, 'slot' => "{$date} #{$slot}", 'source' => 'online'], $system);

            return 'paid';
        });

        if ($state === 'paid') {
            $this->bookings->sendDueSms();
        }

        return ['state' => $state, 'booking' => $booking];
    }

    private function refundDue(object $c, int $amount, string $reason, string $ref, array $stamp): void
    {
        DB::table('online_checkouts')->where('id', $c->id)->update($stamp + ['status' => 'refund_due']);
        DB::table('online_refund_dues')->insert([
            'checkout_id' => $c->id, 'amount' => max(1, $amount), 'reason' => $reason, 'gateway_ref' => mb_substr($ref, 0, 100), 'customer_mobile' => $c->customer_mobile,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($c->slot_hold_id !== null) {
            $own = DB::table('slot_occupancies')->where(['turf_id' => $c->turf_id, 'slot_date' => substr((string) $c->slot_date, 0, 10), 'slot_no' => $c->slot_no, 'slot_hold_id' => $c->slot_hold_id])->exists();
            if ($own) {
                DB::table('slot_occupancies')->where(['turf_id' => $c->turf_id, 'slot_date' => substr((string) $c->slot_date, 0, 10), 'slot_no' => $c->slot_no, 'slot_hold_id' => $c->slot_hold_id])->delete();
                DB::table('slot_holds')->where('id', $c->slot_hold_id)->delete();
            }
        }
        $this->audit->record('online.refund_due', ['online_checkouts', $c->id], null, ['amount' => $amount, 'reason' => $reason, 'ref' => $ref], $this->systemUser());
    }

    // ---------------- housekeeping + the Owner's list ----------------

    /** Cron: a payment page nobody finished. The slot is free already (the hold expired); the row only shows "expired". */
    public function expirePending(): int
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $n = 0;
        foreach (DB::table('online_checkouts')->where('status', 'pending')->where('expires_at', '<=', $now)->limit(200)->get() as $c) {
            // a payment may still arrive late (finalize handles it); here we only stop calling it "pending"
            $n += DB::table('online_checkouts')->where('id', $c->id)->where('status', 'pending')->update(['status' => 'expired', 'updated_at' => now()]);
            if ($c->slot_hold_id !== null) {
                $this->holds->releaseOnline((int) $c->slot_hold_id);
            }
        }

        return $n;
    }

    public function markRefunded(User $owner, int $id, string $reference): void
    {
        abort_unless($owner->isOwnerLike() && $owner->is_active, 403);
        $reference = trim($reference);
        if ($reference === '' || mb_strlen($reference) > 100) {
            throw BookingException::invalid('Write the refund reference from the gateway panel (up to 100 characters).');
        }
        DB::transaction(function () use ($owner, $id, $reference) {
            $d = DB::table('online_refund_dues')->where('id', $id)->lockForUpdate()->first();
            abort_if($d === null, 404);
            if ($d->status === 'done') {
                return;
            }
            DB::table('online_refund_dues')->where('id', $id)->update(['status' => 'done', 'done_by' => $owner->id, 'done_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'done_reference' => $reference, 'updated_at' => now()]);
            $this->audit->record('online.refund_done', ['online_refund_dues', $id], ['status' => 'pending'], ['status' => 'done', 'reference' => $reference, 'amount' => $d->amount], $owner);
        }, 3);
    }
}
