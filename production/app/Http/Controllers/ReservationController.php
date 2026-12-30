<?php

namespace App\Http\Controllers;

use App\Models\SlotReservation;
use App\Services\Booking\BookingService;
use App\Services\Booking\ReservationService;
use App\Services\OfferService;
use App\Services\PriceService;
use App\Support\BusinessClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Staff-side "Reserved" slots (R48). Public visitors can never reach these routes. */
class ReservationController extends Controller
{
    public function store(Request $request, ReservationService $reservations): RedirectResponse
    {
        $data = $request->validate([
            'hold_id' => ['required', 'integer'], 'request_key' => ['required', 'string', 'max:36'], 'name' => ['nullable', 'string', 'max:100'],
            'mobile' => ['nullable', 'string', 'max:25'], 'note' => ['nullable', 'string', 'max:200'],
        ]);
        $r = $reservations->reserve($request->user(), $data);

        return redirect()->route('bookings.index', ['tab' => 'held'])->with('status', 'Slot reserved for '.$r->customer_name.'. No payment and no SMS.');
    }

    private function priceParts(PriceService $prices, int $turfId, string $date, int $slot): array
    {
        $list = $prices->forDate($turfId, $date, $slot);
        $of = app(OfferService::class)->forSlot($turfId, $date, $slot, $list);

        return ['price' => $list - $of['amount'], 'listPrice' => $list, 'offer' => $of['amount'], 'offerName' => $of['name']];
    }

    public function book(Request $request, int $id, BusinessClock $clock, PriceService $prices): View|RedirectResponse
    {
        $r = SlotReservation::query()->findOrFail($id);
        if ($r->status !== 'active') {
            return redirect()->route('calendar', ['date' => $r->slot_date->format('Y-m-d')])->withErrors(['booking' => 'This reservation is no longer active.']);
        }
        $date = $r->slot_date->format('Y-m-d');

        return view('reservations.book', [
            'r' => $r, 'date' => $date, 'label' => $clock->slotLabels($r->slot_no), ...$this->priceParts($prices, (int) $r->turf_id, $date, (int) $r->slot_no), 'requestKey' => (string) Str::uuid(),
        ]);
    }

    public function finalise(Request $request, int $id, BookingService $bookings): RedirectResponse
    {
        $data = $request->validate([
            'request_key' => ['required', 'string', 'max:36'], 'mobile' => ['required', 'string', 'max:25'], 'name' => ['required', 'string', 'max:100'],
            'discount_type' => ['nullable', 'in:none,fixed,percent'], 'discount_value' => ['nullable', 'string', 'max:9'],
            'payment_amount' => ['required', 'string', 'max:9'], 'method' => ['required', 'string', 'max:20'], 'reference' => ['nullable', 'string', 'max:100'],
        ]);
        $booking = $bookings->confirm($request->user(), $data + ['reservation_id' => $id]);

        return redirect()->route('bookings.receipt', $booking->code)->with('status', "Booking {$booking->code} confirmed.");
    }

    public function release(Request $request, int $id, ReservationService $reservations): RedirectResponse
    {
        $r = $reservations->release($request->user(), $id);
        $msg = $r->status === 'released' ? 'The reservation was released. The slot is free again.' : 'This reservation was already closed.';
        if ($request->input('back') === 'calendar') {
            return redirect()->route('calendar', ['date' => $r->slot_date->format('Y-m-d')])->with('status', $msg);
        }

        return redirect()->route('bookings.index', ['tab' => 'held'])->with('status', $r->status === 'released' ? 'The reservation was released. The slot is free again.' : 'This reservation was already closed.');
    }
}
