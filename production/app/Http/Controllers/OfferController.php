<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Services\OfferService;
use App\Services\PriceService;
use App\Support\BusinessClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** R80: Offers (a discount on the match dates of a period). Same permission and the same password unlock as the prices. */
class OfferController extends Controller
{
    public function index(Request $request, OfferService $offers, PriceService $prices, BusinessClock $clock): View
    {
        $turf = $prices->mainTurfId();

        return view('settings.offers', [
            'offers' => $offers->listing($turf), 'unlockedUntil' => $prices->unlockedUntil($request->user()),
            'today' => $clock->today(), 'max' => $clock->addDays($clock->today(), 400), 'clock' => $clock,
        ]);
    }

    public function store(Request $request, OfferService $offers, PriceService $prices): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:'.OfferService::NAME_MAX], 'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d'],
            'amount' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'slot_amount' => ['nullable', 'array'], 'slot_amount.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ], ['from.required' => 'Choose the first match date.', 'to.required' => 'Choose the last match date.', 'from.date_format' => 'Choose the first match date.', 'to.date_format' => 'Choose the last match date.']);
        $all = $request->boolean('all_slots');
        $per = [];
        foreach ((array) ($d['slot_amount'] ?? []) as $slot => $a) {
            if ((int) $a > 0) {
                $per[(int) $slot] = (int) $a;
            }
        }
        try {
            $offers->create($request->user(), $prices->mainTurfId(), $d['name'], $d['from'], $d['to'], $all, (int) ($d['amount'] ?? 0), $per);
        } catch (BookingException $e) {
            return back()->withInput()->withErrors(['offer' => $e->getMessage()]);
        }

        return back()->with('status', 'The offer was saved. It shows on the public site and in the booking windows now.');
    }

    public function toggle(Request $request, int $id, OfferService $offers): RedirectResponse
    {
        try {
            $offers->setActive($request->user(), $id, $request->boolean('active'));
        } catch (BookingException $e) {
            return back()->withErrors(['offer' => $e->getMessage()]);
        }

        return back()->with('status', $request->boolean('active') ? 'The offer is ON.' : 'The offer is OFF.');
    }

    public function remove(Request $request, int $id, OfferService $offers): RedirectResponse
    {
        try {
            $offers->remove($request->user(), $id);
        } catch (BookingException $e) {
            return back()->withErrors(['offer' => $e->getMessage()]);
        }

        return back()->with('status', 'The offer was removed. Bookings already made keep their offer.');
    }
}
