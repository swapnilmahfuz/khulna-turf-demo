<?php

namespace App\Http\Controllers;

use App\Models\Turf;
use App\Services\Booking\BookingService;
use App\Services\Booking\SlotService;
use App\Services\OfferService;
use App\Services\PriceService;
use App\Support\BusinessClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** "Paid later" (R71): write a booking for a slot that has already ended, when the customer paid afterwards. Staff and Owner only; the public site never reaches these routes. */
class LateBookingController extends Controller
{
    private function validDate(string $date, BusinessClock $clock): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
            && $date <= $clock->today() && $date >= $clock->addDays($clock->today(), -7);
    }

    /** Choose the day (last 7 days) and see which ended slots can be written. */
    public function index(Request $request, SlotService $slots, BusinessClock $clock): View
    {
        $today = $clock->today();
        $date = (string) $request->query('date', $today);
        if (! $this->validDate($date, $clock)) {
            $date = $today;
        }

        return view('bookings.late', ['date' => $date, 'today' => $today, 'oldest' => $clock->addDays($today, -7), 'slots' => $slots->forDate($date, $request->user()->id)]);
    }

    private function priceParts(PriceService $prices, int $turfId, string $date, int $slot): array
    {
        $list = $prices->forDate($turfId, $date, $slot);
        $of = app(OfferService::class)->forSlot($turfId, $date, $slot, $list);

        return ['price' => $list - $of['amount'], 'listPrice' => $list, 'offer' => $of['amount'], 'offerName' => $of['name']];
    }

    public function form(Request $request, string $date, int $slot, SlotService $slots, BusinessClock $clock, PriceService $prices): View|RedirectResponse
    {
        $back = redirect()->route('bookings.late', ['date' => $this->validDate($date, $clock) ? $date : $clock->today()]);
        if (! $this->validDate($date, $clock) || $slot < 1 || $slot > 16) {
            return $back->withErrors(['booking' => 'Choose a day from the last 7 days and an ended slot.']);
        }
        $row = $slots->forDate($date, $request->user()->id)[$slot - 1];
        if ($row['status'] !== 'ended') {
            return $back->withErrors(['booking' => $row['status'] === 'booked' ? 'This slot already has a booking. Open it from the register to collect the rest of the money.' : 'Only a slot that has already ended can be written here.']);
        }

        return view('bookings.late_form', ['date' => $date, 'slot' => $slot, 'label' => $clock->slotLabels($slot), ...$this->priceParts($prices, (int) Turf::main()->id, $date, $slot), 'requestKey' => (string) Str::uuid(), 'mustGiveReason' => ! $request->user()->isOwnerLike()]);
    }

    public function store(Request $request, BookingService $bookings): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'], 'slot' => ['required', 'integer', 'between:1,16'], 'request_key' => ['required', 'string', 'max:36'],
            'mobile' => ['required', 'string', 'max:25'], 'name' => ['required', 'string', 'max:100'], 'discount_type' => ['nullable', 'in:none,fixed,percent'], 'discount_value' => ['nullable', 'string', 'max:9'],
            'payment_amount' => ['required', 'string', 'max:9'], 'method' => ['required', 'string', 'max:20'], 'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:200'], 'reason' => ['nullable', 'string', 'max:200'],
        ]);
        $booking = $bookings->confirmLate($request->user(), $data);

        return redirect()->route('bookings.receipt', $booking->code)->with('status', "Paid-later booking {$booking->code} saved. No SMS was sent.");
    }
}
