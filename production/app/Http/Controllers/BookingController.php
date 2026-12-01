<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\SlotHold;
use App\Services\Booking\BookingService;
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
    public function create(Request $request, BusinessClock $clock, PriceService $prices): View|RedirectResponse
    {
        $hold = SlotHold::query()->where('user_id', $request->user()->id)->where('expires_at', '>', $clock->now()->format('Y-m-d H:i:s'))->first();
        if ($hold === null) {
            return redirect()->route('calendar')->withErrors(['booking' => 'Your hold has expired. Please pick the slot again.']);
        }
        $date = substr((string) $hold->slot_date->format('Y-m-d'), 0, 10);
        $label = $clock->slotLabels($hold->slot_no);

        return view('bookings.create', [
            'hold' => $hold, 'date' => $date, 'label' => $label, 'price' => $prices->forDate($hold->turf_id, $date, $hold->slot_no),
            'secondsLeft' => max(0, (int) $clock->now()->diffInSeconds($hold->expires_at, false)), 'requestKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, BookingService $bookings): RedirectResponse
    {
        $data = $request->validate([
            'hold_id' => ['required', 'integer'], 'request_key' => ['required', 'string', 'max:36'], 'mobile' => ['required', 'string', 'max:11'],
            'name' => ['required', 'string', 'max:100'], 'discount_type' => ['nullable', 'in:none,fixed,percent'], 'discount_value' => ['nullable', 'string', 'max:9'],
            'payment_amount' => ['required', 'string', 'max:9'], 'method' => ['required', 'string', 'max:20'], 'reference' => ['nullable', 'string', 'max:100'],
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
