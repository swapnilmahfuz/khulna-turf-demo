<?php

namespace App\Services\Booking;

use App\Exceptions\BookingException;
use App\Exceptions\PinLockedException;
use App\Exceptions\PinNotSetException;
use App\Models\Booking;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\OfferService;
use App\Services\PermissionService;
use App\Services\PriceService;
use App\Services\Sms\SmsOutbox;
use App\Services\Sms\SmsTexts;
use App\Services\VoidPin;
use App\Services\Watch\WatchCredentials;
use App\Support\BookingCode;
use App\Support\BusinessClock;
use App\Support\Fmt;
use App\Support\Phone;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every money-changing booking action is ONE database transaction that locks the rows it changes (docs/04 §4).
 * Every request carries a request_key; replaying it returns the original result and changes nothing.
 */
class BookingService
{
    public function __construct(
        private BusinessClock $clock,
        private PriceService $prices,
        private OfferService $offers,
        private PermissionService $permissions,
        private Audit $audit,
        private SmsOutbox $sms,
        private SmsTexts $texts,
        private WatchCredentials $watch,
        private VoidPin $pin,
    ) {}

    /**
     * Confirm a booking from the user's own live hold, with the first payment (> ৳0).
     *
     * @param  array{hold_id:int|string,request_key:string,mobile:string,name:string,discount_type?:string,discount_value?:int|string,payment_amount:int|string,method:string,reference?:?string}  $in
     */
    public function confirm(User $user, array $in): Booking
    {
        abort_unless($this->permissions->can($user, 'booking.create') && $this->permissions->can($user, 'booking.collect'), 403);
        $key = $this->requestKey($in['request_key'] ?? null);
        $name = trim((string) ($in['name'] ?? ''));
        $mobile = Phone::normalize((string) ($in['mobile'] ?? '')) ?? '';
        if ($name === '' || mb_strlen($name) > 100) {
            throw BookingException::invalid('Enter the customer name (up to 100 characters).');
        }
        if (! preg_match('/^01[3-9]\d{8}$/', $mobile)) {
            throw BookingException::invalid('Enter a valid mobile number (01XXXXXXXXX or +8801XXXXXXXXX).');
        }
        $discountType = (string) ($in['discount_type'] ?? 'none');
        $discountValue = $this->wholeNumber($in['discount_value'] ?? 0, 'discount');
        if ($discountValue > 0 && ! $this->permissions->can($user, 'booking.discount')) {
            abort(403);
        }
        $payment = $this->wholeNumber($in['payment_amount'] ?? null, 'payment');
        $note = trim((string) ($in['note'] ?? ''));
        if (mb_strlen($note) > 200) {
            throw BookingException::invalid('The note can be up to 200 characters.');
        }
        $reference = Money::checkMethod((string) ($in['method'] ?? ''), $in['reference'] ?? null);
        $method = (string) $in['method'];

        // the same request sent again (double click, retry after a network error): give back the first result
        if ($again = $this->replay($key)) {
            return $again;
        }

        $booking = DB::transaction(function () use ($user, $in, $key, $name, $mobile, $note, $discountType, $discountValue, $payment, $method, $reference) {
            $reservationId = (int) ($in['reservation_id'] ?? 0);
            if ($reservationId > 0) {
                // finalise a RESERVED slot (R48): the slot is already ours, no timer
                $res = DB::table('slot_reservations')->where('id', $reservationId)->lockForUpdate()->first();
                if ($res === null) {
                    throw BookingException::invalid('This reservation was not found.');
                }
                if ($res->status !== 'active') {
                    $again = Booking::query()->where('request_key', $key)->lockForUpdate()->first();
                    if ($again !== null) {
                        return $again;
                    }
                    throw BookingException::invalid('This reservation is no longer active (it was released, used or expired).');
                }
                $now = $this->clock->now();
                $date = substr((string) $res->slot_date, 0, 10);
                $slot = (int) $res->slot_no;
                $hold = (object) ['turf_id' => $res->turf_id, 'id' => null];
                $note = $note !== '' ? $note : mb_substr(trim((string) $res->note), 0, 200);   // the reservation's note travels with it
                $occ = DB::table('slot_occupancies')->where(['turf_id' => $res->turf_id, 'slot_date' => $date, 'slot_no' => $slot])->lockForUpdate()->first();
                if ($occ === null || $occ->kind !== 'reserved') {
                    throw BookingException::invalid('This reservation is no longer active.');
                }
                if ($this->clock->isEnded($date, $slot, $now)) {
                    throw BookingException::pastSlot();
                }
            } else {
                $holdId = (int) ($in['hold_id'] ?? 0);
                // lock the hold FIRST: a locking read always sees the newest committed data (a plain read would use an old snapshot)
                $hold = DB::table('slot_holds')->where('id', $holdId)->where('user_id', $user->id)->lockForUpdate()->first();
                if ($hold === null) {
                    // the hold is gone: either it expired, or the same request just won in another process
                    $again = Booking::query()->where('request_key', $key)->lockForUpdate()->first();
                    if ($again !== null) {
                        return $again;
                    }
                    throw BookingException::holdExpired();
                }
                $now = $this->clock->now();
                $date = substr((string) $hold->slot_date, 0, 10);
                $slot = (int) $hold->slot_no;
                $occ = DB::table('slot_occupancies')->where(['turf_id' => $hold->turf_id, 'slot_date' => $date, 'slot_no' => $slot])->lockForUpdate()->first();
                if ($occ === null || $occ->kind !== 'hold' || (int) $occ->slot_hold_id !== (int) $hold->id || $hold->expires_at <= $now->format('Y-m-d H:i:s')) {
                    throw BookingException::holdExpired();
                }
                if ($this->clock->isEnded($date, $slot, $now)) {
                    throw BookingException::pastSlot();
                }
            }

            $base = $this->prices->forDate((int) $hold->turf_id, $date, $slot);   // recomputed from the CURRENT settings
            $of = $this->offers->forSlot((int) $hold->turf_id, $date, $slot, $base);   // R80: the offer of that match date, if any
            $d = Money::discount($base - $of['amount'], $discountType, $discountValue);   // a staff discount comes off the price after the offer
            if ($payment < 1 || $payment > $d['total']) {
                throw BookingException::paymentInvalid();
            }

            $customerId = $this->upsertCustomer((int) $hold->turf_id, $name, $mobile);
            $start = $this->clock->slotStart($date, $slot);
            $id = DB::table('bookings')->insertGetId([
                'turf_id' => $hold->turf_id, 'customer_id' => $customerId, 'code' => BookingCode::next((int) $hold->turf_id, $date, $slot), 'verify_token' => Str::random(32), 'request_key' => $key,
                'slot_date' => $date, 'slot_no' => $slot, 'starts_at' => $start->format('Y-m-d H:i:s'), 'ends_at' => $this->clock->slotEnd($date, $slot)->format('Y-m-d H:i:s'),
                'customer_name_snapshot' => $name, 'customer_mobile_snapshot' => $mobile, 'note' => $note !== '' ? $note : null, 'day_type' => $this->clock->dayType($date), 'base_price' => $base,
                'discount_type' => $d['type'], 'discount_value' => $d['value'], 'discount_amount' => $d['amount'], 'offer_amount' => $of['amount'], 'offer_name' => $of['name'], 'total' => $d['total'],
                'paid_total' => $payment, 'refunded_total' => 0, 'status' => 'confirmed', 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('booking_payments')->insert([
                'booking_id' => $id, 'amount' => $payment, 'method' => $method, 'reference' => $reference, 'kind' => 'advance', 'received_by' => $user->id,
                'received_at' => $now->format('Y-m-d H:i:s'), 'request_key' => $key, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('booking_status_history')->insert(['booking_id' => $id, 'from_status' => null, 'to_status' => 'confirmed', 'user_id' => $user->id, 'created_at' => now()]);

            // the slot: hold -> booking (same row, same primary key)
            DB::table('slot_occupancies')->where(['turf_id' => $hold->turf_id, 'slot_date' => $date, 'slot_no' => $slot])
                ->update(['kind' => 'booking', 'booking_id' => $id, 'slot_hold_id' => null, 'expires_at' => null, 'updated_at' => now()]);
            if ($hold->id !== null) {
                DB::table('slot_holds')->where('id', $hold->id)->delete();
            } else {
                DB::table('slot_reservations')->where('id', $reservationId)->update(['status' => 'converted', 'booking_id' => $id, 'updated_at' => now()]);
                $this->audit->record('reservation.convert', ['SlotReservation', $reservationId], ['status' => 'active'], ['status' => 'converted', 'booking_id' => $id], $user);
            }

            $booking = Booking::findOrFail($id);
            // SMS #1. If it is paid in full right now, it carries the watch login and there will be no second SMS.
            $watch = $booking->due === 0 ? $this->watch->issue($booking) : null;
            $this->sms->queue("booking.confirmed:{$id}", $booking, $this->texts->confirmed($booking, $watch));
            $this->audit->record('booking.create', $booking, null, ['code' => $booking->code, 'total' => $booking->total, 'paid' => $payment, 'slot' => "{$date} #{$slot}"], $user);

            return $booking;
        }, 3);

        $this->sendDueSms();

        return $booking;
    }

    /** Collect more money on a confirmed booking (never more than the due amount). */
    public function collectPayment(User $user, string $code, array $in): Booking
    {
        abort_unless($this->permissions->can($user, 'booking.collect'), 403);
        $key = $this->requestKey($in['request_key'] ?? null);
        $amount = $this->wholeNumber($in['amount'] ?? null, 'payment');
        $reference = Money::checkMethod((string) ($in['method'] ?? ''), $in['reference'] ?? null);
        $method = (string) $in['method'];

        $booking = DB::transaction(function () use ($user, $code, $key, $amount, $method, $reference) {
            $row = DB::table('bookings')->where('code', $code)->lockForUpdate()->first();
            abort_if($row === null, 404);
            if (DB::table('booking_payments')->where('request_key', $key)->where('booking_id', $row->id)->exists()) {
                return Booking::findOrFail($row->id);   // the same request again: nothing changes
            }
            if ($row->status === 'voided') {
                throw BookingException::voided();
            }
            $due = $row->total - ($row->paid_total - $row->refunded_total);
            if ($amount < 1) {
                throw BookingException::paymentInvalid('The payment must be more than ৳0.');
            }
            if ($amount > $due) {
                throw BookingException::exceedsDue($due);
            }
            DB::table('booking_payments')->insert([
                'booking_id' => $row->id, 'amount' => $amount, 'method' => $method, 'reference' => $reference, 'kind' => 'additional', 'received_by' => $user->id,
                'received_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'request_key' => $key, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('bookings')->where('id', $row->id)->update(['paid_total' => $row->paid_total + $amount, 'updated_at' => now()]);
            $booking = Booking::findOrFail($row->id);
            $this->audit->record('booking.payment', $booking, ['paid' => $row->paid_total], ['paid' => $booking->paid_total, 'amount' => $amount, 'method' => $method], $user);
            if ($booking->due === 0 && ! $booking->late_entry) {
                // the first time it is fully paid (never for a "Paid later" booking: its match is over): watch login + the one "fully paid" SMS (never a second)
                $watch = $this->watch->issue($booking);
                $this->sms->queue("booking.fully_paid:{$booking->id}", $booking, $this->texts->fullyPaid($booking, $watch));
            }

            return $booking;
        }, 3);

        $this->sendDueSms();

        return $booking;
    }

    /**
     * Void a booking. Needs the void PIN from Staff and Owner alike (R18). The refund is decided once, here:
     * $refund = ['amount' => 1..paid, 'method' => ..., 'reference' => ..., 'request_key' => uuid] or null to keep the money.
     */
    public function void(User $user, string $code, string $reason, string $pin, ?array $refund = null): Booking
    {
        abort_unless($this->permissions->can($user, 'booking.void'), 403);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw BookingException::invalid('Enter the reason for the void (up to 255 characters).');
        }
        $refundData = null;
        if ($refund !== null) {
            abort_unless($this->permissions->can($user, 'booking.refund'), 403);
            // an ONLINE booking is paid back by the Owner from the gateway panel (R37): the method is fixed and the system lists it as "refund due"
            $online = DB::table('bookings')->where('code', $code)->value('source') === 'online';
            $refundData = [
                'amount' => $this->wholeNumber($refund['amount'] ?? null, 'refund'),
                'method' => $online ? 'online' : (string) ($refund['method'] ?? ''),
                'reference' => $online ? 'Refund due: pay back from the payment gateway panel' : Money::checkMethod((string) ($refund['method'] ?? ''), $refund['reference'] ?? null),
                'request_key' => $this->requestKey($refund['request_key'] ?? null),
                'online' => $online,
            ];
        }

        // The PIN is checked in its OWN transaction first, so wrong tries are counted even if the void is then refused.
        try {
            if (! $this->pin->verify($user, $pin)) {
                throw BookingException::pinInvalid();
            }
        } catch (PinLockedException $e) {
            throw BookingException::pinLocked($e->until->format('g:i a'));
        } catch (PinNotSetException) {
            throw BookingException::pinNotSet();
        }
        $verifiedAt = $this->clock->now()->format('Y-m-d H:i:s');

        $booking = DB::transaction(function () use ($user, $code, $reason, $refundData, $verifiedAt) {
            $row = DB::table('bookings')->where('code', $code)->lockForUpdate()->first();
            abort_if($row === null, 404);
            if ($row->status === 'voided') {
                throw BookingException::voided();
            }
            if ($refundData !== null) {
                if ($refundData['amount'] < 1 || $refundData['amount'] > $row->paid_total) {
                    throw BookingException::refundExceedsPaid((int) $row->paid_total);
                }
                if (! in_array($refundData['method'], Money::METHODS, true) || ($refundData['method'] === 'online' && ! $refundData['online'])) {
                    throw BookingException::invalid('Choose how the refund is paid.');
                }
            }
            $now = $this->clock->now()->format('Y-m-d H:i:s');
            DB::table('bookings')->where('id', $row->id)->update(['status' => 'voided', 'refunded_total' => $refundData['amount'] ?? 0, 'updated_at' => now()]);
            DB::table('booking_voids')->insert(['booking_id' => $row->id, 'reason' => $reason, 'initiated_by' => $user->id, 'pin_verified_at' => $verifiedAt, 'created_at' => $now]);
            DB::table('booking_status_history')->insert(['booking_id' => $row->id, 'from_status' => 'confirmed', 'to_status' => 'voided', 'reason' => $reason, 'user_id' => $user->id, 'created_at' => now()]);
            if ($refundData !== null) {
                DB::table('refunds')->insert([
                    'source_type' => 'booking', 'source_id' => $row->id, 'amount' => $refundData['amount'], 'method' => $refundData['method'], 'reference' => $refundData['reference'],
                    'reason' => $reason, 'processed_by' => $user->id, 'refunded_at' => $now, 'request_key' => $refundData['request_key'], 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($refundData['online']) {
                    $ref = DB::table('booking_payments')->where('booking_id', $row->id)->where('method', 'online')->orderBy('id')->value('reference');
                    DB::table('online_refund_dues')->insert([
                        'booking_id' => $row->id, 'amount' => $refundData['amount'], 'reason' => 'void', 'gateway_ref' => $ref, 'customer_mobile' => $row->customer_mobile_snapshot,
                        'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
            // free the slot
            DB::table('slot_occupancies')->where(['turf_id' => $row->turf_id, 'slot_date' => substr((string) $row->slot_date, 0, 10), 'slot_no' => $row->slot_no, 'booking_id' => $row->id])->delete();
            $booking = Booking::findOrFail($row->id);
            $this->watch->revoke($booking);
            $this->sms->cancelUnsent($booking->id);   // a void never sends an SMS
            $this->audit->record('booking.void', $booking, ['status' => 'confirmed', 'paid' => $row->paid_total], ['status' => 'voided', 'reason' => $reason, 'refund' => $refundData['amount'] ?? 0, 'kept' => $row->paid_total - ($refundData['amount'] ?? 0)], $user);

            return $booking;
        }, 3);

        return $booking;
    }

    /** Staff presses "Authorize Entry": only when fully paid, not voided, once. A QR alone never opens the gate. */
    public function authorizeEntry(User $user, string $code): Booking
    {
        abort_unless($this->permissions->can($user, 'entry.authorize'), 403);

        return DB::transaction(function () use ($user, $code) {
            $row = DB::table('bookings')->where('code', $code)->lockForUpdate()->first();
            abort_if($row === null, 404);
            if ($row->status === 'voided') {
                throw BookingException::voided();
            }
            if ($row->entry_authorized_at !== null) {
                throw BookingException::alreadyEntered();
            }
            $due = $row->total - ($row->paid_total - $row->refunded_total);
            if ($due > 0) {
                throw BookingException::notFullyPaid($due);
            }
            DB::table('bookings')->where('id', $row->id)->update(['entry_authorized_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'entry_authorized_by' => $user->id, 'updated_at' => now()]);
            $booking = Booking::findOrFail($row->id);
            $this->audit->record('booking.entry', $booking, null, ['by' => $user->id], $user);

            return $booking;
        }, 3);
    }

    /** Printing or reprinting only counts the print; it never sends an SMS or records a payment. */
    public function countPrint(Booking $booking): void
    {
        DB::table('bookings')->where('id', $booking->id)->increment('receipt_print_count');
    }

    /** After a commit: try to send what is queued now. A failure is retried by the scheduler and never affects the booking. */
    public function sendDueSms(): void
    {
        try {
            $this->sms->process();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * "Paid later" (R71): the match is over, nobody turned the slot into a booking (a hold or a reserved slot ended by itself), and the customer paid afterwards.
     * Staff and Owner may write it for the last 7 days; Staff must give the reason. The money is received NOW (today's cash), the match date stays the old day.
     * No SMS and no live-watch login (the match is over). The primary key of slot_occupancies still makes a double booking impossible.
     *
     * @param  array{date:string,slot:int|string,request_key:string,mobile:string,name:string,payment_amount:int|string,method:string,reference?:?string,discount_type?:string,discount_value?:int|string,note?:?string,reason?:?string}  $in
     */
    public function confirmLate(User $user, array $in): Booking
    {
        abort_unless($this->permissions->can($user, 'booking.late') && $this->permissions->can($user, 'booking.collect'), 403);
        $key = $this->requestKey($in['request_key'] ?? null);
        $name = trim((string) ($in['name'] ?? ''));
        $mobile = Phone::normalize((string) ($in['mobile'] ?? '')) ?? '';
        if ($name === '' || mb_strlen($name) > 100) {
            throw BookingException::invalid('Enter the customer name (up to 100 characters).');
        }
        if (! preg_match('/^01[3-9]\d{8}$/', $mobile)) {
            throw BookingException::invalid('Enter a valid mobile number (01XXXXXXXXX or +8801XXXXXXXXX).');
        }
        $date = (string) ($in['date'] ?? '');
        $slot = (int) ($in['slot'] ?? 0);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)) || $slot < 1 || $slot > 16) {
            throw BookingException::invalid('Choose the day and the slot again.');
        }
        $reason = trim((string) ($in['reason'] ?? ''));
        if (mb_strlen($reason) > 200) {
            throw BookingException::invalid('The reason can be up to 200 characters.');
        }
        if (! $user->isOwnerLike() && mb_strlen($reason) < 3) {
            throw BookingException::invalid('Write why this is entered late (for example: paid after the match).');
        }
        $note = trim((string) ($in['note'] ?? ''));
        if (mb_strlen($note) > 200) {
            throw BookingException::invalid('The note can be up to 200 characters.');
        }
        $discountType = (string) ($in['discount_type'] ?? 'none');
        $discountValue = $this->wholeNumber($in['discount_value'] ?? 0, 'discount');
        if ($discountValue > 0 && ! $this->permissions->can($user, 'booking.discount')) {
            abort(403);
        }
        $payment = $this->wholeNumber($in['payment_amount'] ?? null, 'payment');
        $reference = Money::checkMethod((string) ($in['method'] ?? ''), $in['reference'] ?? null);
        $method = (string) $in['method'];

        if ($again = $this->replay($key)) {
            return $again;
        }

        $booking = DB::transaction(function () use ($user, $key, $name, $mobile, $date, $slot, $reason, $note, $discountType, $discountValue, $payment, $method, $reference) {
            $now = $this->clock->now();
            $today = $this->clock->today();
            $oldest = $this->clock->addDays($today, -7);
            if ($date > $today || $date < $oldest) {
                throw BookingException::invalid('A "Paid later" booking can be written for the last 7 days only (from '.Fmt::numDate($oldest).' to today).');
            }
            if (! $this->clock->isEnded($date, $slot, $now)) {
                throw BookingException::invalid('This slot has not ended yet. Book it in the normal way.');
            }
            $turfId = (int) DB::table('turfs')->value('id');
            $pk = ['turf_id' => $turfId, 'slot_date' => $date, 'slot_no' => $slot];
            $occ = DB::table('slot_occupancies')->where($pk)->lockForUpdate()->first();
            $reservation = null;
            if ($occ !== null) {
                if ($occ->kind === 'booking') {
                    throw BookingException::invalid('This slot already has a booking. Open it from the booking register to collect the rest of the money.');
                }
                if ($occ->kind === 'block') {
                    throw BookingException::invalid('This slot was blocked (maintenance). It cannot be booked.');
                }
                if ($occ->kind === 'reserved') {
                    // the slot was only kept for this customer and the time passed: finalise that reservation
                    $reservation = DB::table('slot_reservations')->where($pk)->where('status', 'active')->lockForUpdate()->first();
                }
            }

            $base = $this->prices->forDate($turfId, $date, $slot);
            $of = $this->offers->forSlot($turfId, $date, $slot, $base);
            $d = Money::discount($base - $of['amount'], $discountType, $discountValue);
            if ($payment < 1 || $payment > $d['total']) {
                throw BookingException::paymentInvalid();
            }
            $note = $note !== '' ? $note : ($reservation !== null ? mb_substr(trim((string) $reservation->note), 0, 200) : '');

            $customerId = $this->upsertCustomer($turfId, $name, $mobile);
            $id = DB::table('bookings')->insertGetId([
                'turf_id' => $turfId, 'customer_id' => $customerId, 'code' => BookingCode::next($turfId, $date, $slot), 'verify_token' => Str::random(32), 'request_key' => $key,
                'slot_date' => $date, 'slot_no' => $slot, 'starts_at' => $this->clock->slotStart($date, $slot)->format('Y-m-d H:i:s'), 'ends_at' => $this->clock->slotEnd($date, $slot)->format('Y-m-d H:i:s'),
                'customer_name_snapshot' => $name, 'customer_mobile_snapshot' => $mobile, 'note' => $note !== '' ? $note : null, 'late_entry' => true, 'late_reason' => $reason !== '' ? $reason : null,
                'day_type' => $this->clock->dayType($date), 'base_price' => $base, 'discount_type' => $d['type'], 'discount_value' => $d['value'], 'discount_amount' => $d['amount'], 'offer_amount' => $of['amount'], 'offer_name' => $of['name'], 'total' => $d['total'],
                'paid_total' => $payment, 'refunded_total' => 0, 'status' => 'confirmed', 'created_by' => $user->id,
                'entry_authorized_at' => $now->format('Y-m-d H:i:s'), 'entry_authorized_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('booking_payments')->insert([
                'booking_id' => $id, 'amount' => $payment, 'method' => $method, 'reference' => $reference, 'kind' => 'advance', 'received_by' => $user->id,
                'received_at' => $now->format('Y-m-d H:i:s'), 'request_key' => $key, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('booking_status_history')->insert(['booking_id' => $id, 'from_status' => null, 'to_status' => 'confirmed', 'user_id' => $user->id, 'created_at' => now()]);

            // the slot: whatever was left on it goes, and the booking takes it (the primary key decides if two people try at once)
            if ($occ !== null) {
                if ($occ->slot_hold_id !== null) {
                    DB::table('slot_occupancies')->where($pk)->update(['kind' => 'booking', 'booking_id' => $id, 'slot_hold_id' => null, 'expires_at' => null, 'updated_at' => now()]);
                    DB::table('slot_holds')->where('id', $occ->slot_hold_id)->delete();
                } else {
                    DB::table('slot_occupancies')->where($pk)->update(['kind' => 'booking', 'booking_id' => $id, 'expires_at' => null, 'updated_at' => now()]);
                }
            } else {
                try {
                    DB::table('slot_occupancies')->insert($pk + ['kind' => 'booking', 'booking_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
                } catch (QueryException $e) {
                    throw BookingException::slotTaken();   // somebody booked it in the same moment
                }
            }
            if ($reservation !== null) {
                DB::table('slot_reservations')->where('id', $reservation->id)->update(['status' => 'converted', 'booking_id' => $id, 'updated_at' => now()]);
                $this->audit->record('reservation.convert', ['SlotReservation', (int) $reservation->id], ['status' => 'active'], ['status' => 'converted', 'booking_id' => $id], $user);
            }
            $booking = Booking::findOrFail($id);
            $this->audit->record('booking.late', $booking, null, ['slot' => "{$date} #{$slot}", 'total' => $booking->total, 'paid' => $payment, 'method' => $method, 'reason' => $reason], $user);

            return $booking;   // no SMS and no watch login: the match is over
        }, 3);

        return $booking;
    }

    private function replay(string $key): ?Booking
    {
        $b = Booking::query()->where('request_key', $key)->first();

        return $b;
    }

    public function upsertCustomer(int $turfId, string $name, string $mobile): int
    {
        $existing = DB::table('customers')->where(['turf_id' => $turfId, 'mobile' => $mobile])->lockForUpdate()->first();
        if ($existing !== null) {
            DB::table('customers')->where('id', $existing->id)->update(['name' => $name, 'updated_at' => now()]);

            return (int) $existing->id;
        }

        return (int) DB::table('customers')->insertGetId(['turf_id' => $turfId, 'name' => $name, 'mobile' => $mobile, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function requestKey(mixed $key): string
    {
        $key = (string) $key;
        if (! preg_match('/^[0-9a-fA-F-]{36}$/', $key)) {
            throw BookingException::invalid('The form is out of date. Please reload the page and try again.');
        }

        return strtolower($key);
    }

    private function wholeNumber(mixed $v, string $what): int
    {
        if (is_int($v)) {
            return $v;
        }
        if (is_string($v) && preg_match('/^\d{1,9}$/', trim($v))) {
            return (int) trim($v);
        }
        throw $what === 'payment' || $what === 'refund'
            ? BookingException::paymentInvalid('Enter the amount in whole taka (numbers only).')
            : BookingException::invalid('Enter the discount in whole taka (numbers only).');
    }

    public function mainTurfId(): int
    {
        return Turf::main()->id;
    }
}
