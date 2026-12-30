<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\SlotHold;
use App\Services\Booking\BookingService;
use App\Services\Booking\ReservationService;
use App\Services\OfferService;
use App\Services\PermissionService;
use App\Services\PriceService;
use App\Services\Settings;
use App\Services\Watch\WatchCredentials;
use App\Support\BusinessClock;
use App\Support\Qr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BookingController extends Controller
{
    /** The booking register: search every booking by mobile number (also name or code), with simple filters. */
    public function index(Request $request, BusinessClock $clock): View
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:60'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'in:all,due,paid,void'], 'tab' => ['nullable', 'in:all,held'], 'source' => ['nullable', 'in:all,staff,online'],
        ]);
        $q = trim((string) ($data['q'] ?? ''));
        $query = Booking::query();
        if ($q !== '') {
            $digits = preg_replace('/\D+/', '', $q);
            $like = fn (string $v) => '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v).'%';
            if (strlen($digits) >= 3 && preg_match('/^[\d\s+\-()]+$/', $q)) {
                $digits = preg_replace('/^(?:\+?88)?(?=01)/', '', $digits);   // +8801711... or 8801711... -> 01711...
                $query->where('customer_mobile_snapshot', 'like', $like($digits));
            } elseif (preg_match('/^kt-?\d+(-\d+)?$/i', $q)) {
                $query->where('code', 'like', $like(strtoupper(preg_replace('/^kt-?/i', 'KT-', $q))));
            } else {
                $query->where('customer_name_snapshot', 'like', $like($q));
            }
        }
        if (! empty($data['from'])) {
            $query->where('slot_date', '>=', $data['from']);
        }
        if (! empty($data['to'])) {
            $query->where('slot_date', '<=', $data['to']);
        }
        match ($data['status'] ?? 'all') {
            'void' => $query->where('status', 'voided'),
            'due' => $query->where('status', 'confirmed')->whereRaw('CAST(total AS SIGNED) - (CAST(paid_total AS SIGNED) - CAST(refunded_total AS SIGNED)) > 0'),
            'paid' => $query->where('status', 'confirmed')->whereRaw('CAST(total AS SIGNED) - (CAST(paid_total AS SIGNED) - CAST(refunded_total AS SIGNED)) <= 0'),
            default => null,
        };
        if (in_array($data['source'] ?? 'all', ['staff', 'online'], true)) {
            $query->where('source', $data['source']);
        }

        $res = app(ReservationService::class);
        $held = $res->active();

        return view('bookings.index', [
            'tab' => $request->query('tab') === 'held' ? 'held' : 'all', 'held' => $held, 'heldClosed' => $res->recentClosed(), 'canReserve' => $request->user()->can('booking.create'),
            'rows' => $query->orderByDesc('slot_date')->orderByDesc('slot_no')->orderByDesc('id')->paginate(50)->withQueryString(),
            'f' => ['q' => $q, 'from' => $data['from'] ?? '', 'to' => $data['to'] ?? '', 'status' => $data['status'] ?? 'all', 'source' => $data['source'] ?? 'all'],
            'clock' => $clock,
        ]);
    }

    /** R80: what the booking form shows: price (after an offer), list price, the offer. */
    private function priceParts(PriceService $prices, int $turfId, string $date, int $slot): array
    {
        $list = $prices->forDate($turfId, $date, $slot);
        $of = app(OfferService::class)->forSlot($turfId, $date, $slot, $list);

        return ['price' => $list - $of['amount'], 'listPrice' => $list, 'offer' => $of['amount'], 'offerName' => $of['name']];
    }

    public function create(Request $request, BusinessClock $clock, PriceService $prices): View|RedirectResponse
    {
        $hold = SlotHold::query()->where('user_id', $request->user()->id)->where('expires_at', '>', $clock->now()->format('Y-m-d H:i:s'))->first();
        if ($hold === null) {
            return redirect()->route('calendar')->withErrors(['booking' => 'Your hold has expired. Please pick the slot again.']);
        }
        $date = substr((string) $hold->slot_date->format('Y-m-d'), 0, 10);
        $label = $clock->slotLabels($hold->slot_no);

        return view('bookings.create', [
            'hold' => $hold, 'date' => $date, 'label' => $label, ...$this->priceParts($prices, (int) $hold->turf_id, $date, (int) $hold->slot_no),
            'secondsLeft' => max(0, (int) $clock->now()->diffInSeconds($hold->expires_at, false)), 'requestKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, BookingService $bookings): RedirectResponse
    {
        $data = $request->validate([
            'hold_id' => ['required', 'integer'], 'request_key' => ['required', 'string', 'max:36'], 'mobile' => ['required', 'string', 'max:25'],
            'name' => ['required', 'string', 'max:100'], 'discount_type' => ['nullable', 'in:none,fixed,percent'], 'discount_value' => ['nullable', 'string', 'max:9'],
            'payment_amount' => ['required', 'string', 'max:9'], 'method' => ['required', 'string', 'max:20'], 'reference' => ['nullable', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:200'],
        ]);
        $booking = $bookings->confirm($request->user(), $data);

        return redirect()->route('bookings.receipt', $booking->code)->with('status', "Booking {$booking->code} confirmed.");
    }

    public function show(Request $request, string $code, PermissionService $perm, WatchCredentials $watch): View
    {
        $booking = Booking::query()->where('code', $code)->firstOrFail();

        return view('bookings.show', [
            'b' => $booking, 'payments' => $booking->payments, 'refund' => $booking->refund,
            'void' => DB::table('booking_voids')->where('booking_id', $booking->id)->first(),
            'sms' => DB::table('sms_outbox')->where('booking_id', $booking->id)->orderBy('id')->get(),
            'watch' => $perm->can($request->user(), 'watch.reprint') ? $watch->reveal($booking) : null,
            'labels' => app(BusinessClock::class)->slotLabels($booking->slot_no),
        ]);
    }

    public function pay(Request $request, string $code, BookingService $bookings): RedirectResponse
    {
        $data = $request->validate(['request_key' => ['required', 'string', 'max:36'], 'amount' => ['required', 'string', 'max:9'], 'method' => ['required', 'string', 'max:20'], 'reference' => ['nullable', 'string', 'max:100']]);
        $b = $bookings->collectPayment($request->user(), $code, $data);

        return redirect()->route('bookings.show', $b->code)->with('status', 'Payment saved.');
    }

    public function void(Request $request, string $code, BookingService $bookings): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'], 'pin' => ['required', 'string', 'max:12'], 'refund' => ['nullable', 'boolean'],
            'refund_amount' => ['nullable', 'string', 'max:9'], 'refund_method' => ['nullable', 'string', 'max:20'], 'refund_reference' => ['nullable', 'string', 'max:100'], 'refund_key' => ['nullable', 'string', 'max:36'],
        ]);
        $refund = ! empty($data['refund']) ? ['amount' => $data['refund_amount'] ?? null, 'method' => $data['refund_method'] ?? '', 'reference' => $data['refund_reference'] ?? null, 'request_key' => $data['refund_key'] ?? ''] : null;
        $b = $bookings->void($request->user(), $code, $data['reason'], $data['pin'], $refund);

        return redirect()->route('bookings.show', $b->code)->with('status', 'The booking was voided and the slot is free again.');
    }

    public function entry(Request $request, string $code, BookingService $bookings): RedirectResponse
    {
        $b = $bookings->authorizeEntry($request->user(), $code);

        return redirect()->route('bookings.show', $b->code)->with('status', 'Entry authorized.');
    }

    public function receipt(Request $request, string $code, BookingService $bookings, PermissionService $perm, WatchCredentials $watch, Settings $settings): View
    {
        $b = Booking::query()->where('code', $code)->firstOrFail();
        $bookings->countPrint($b);
        $b->refresh();

        return view('bookings.receipt', [
            'b' => $b, 'payments' => $b->payments, 'labels' => app(BusinessClock::class)->slotLabels($b->slot_no),
            'qr' => Qr::dataUri(route('verify.public', $b->verify_token)), 'footer' => $settings->get('receipt_footer'),
            'watch' => $perm->can($request->user(), 'watch.reprint') && ! $b->isVoided() ? $watch->reveal($b) : null,
            'phone' => $settings->get('contact_phone'),
        ]);
    }
}
