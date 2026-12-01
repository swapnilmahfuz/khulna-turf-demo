<?php

namespace App\Http\Controllers;

use App\Services\PriceService;
use App\Services\Settings;
use App\Services\VoidPin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class SettingsController extends Controller
{
    public function index(VoidPin $pin, Settings $settings): View
    {
        return view('settings.index', [
            'pinIsSet' => $pin->isSet(),
            'staffDays' => $settings->get('staff_advance_days'),
            'holdMinutes' => $settings->get('hold_minutes'),
            'footer' => $settings->get('receipt_footer'),
            'phone' => $settings->get('contact_phone'),
        ]);
    }

    public function updateGeneral(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'staff_advance_days' => ['required', 'integer', 'min:1', 'max:365'],
            'hold_minutes' => ['required', 'integer', 'min:1', 'max:30'],
            'receipt_footer' => ['nullable', 'string', 'max:150'],
            'contact_phone' => ['nullable', 'string', 'max:20'],
        ]);
        foreach (['staff_advance_days', 'hold_minutes'] as $k) {
            $settings->set($k, (int) $data[$k], $request->user());
        }
        foreach (['receipt_footer', 'contact_phone'] as $k) {
            $settings->set($k, (string) ($data[$k] ?? ''), $request->user());
        }

        return back()->with('status', 'Settings saved.');
    }

    public function updatePin(Request $request, VoidPin $pin): RedirectResponse
    {
        $data = $request->validate(['pin' => ['required', 'digits:6', 'confirmed']]);
        $pin->set($request->user(), $data['pin']);

        return back()->with('status', 'The void PIN was saved. Staff and Owner both use this PIN to void a booking.');
    }

    public function prices(PriceService $prices): View
    {
        return view('settings.prices', ['table' => $prices->table($prices->mainTurfId())]);
    }

    public function updatePrices(Request $request, PriceService $prices): RedirectResponse
    {
        $data = $request->validate([
            'prices' => ['required', 'array'],
            'prices.weekday.*' => ['required', 'integer', 'min:1', 'max:1000000'],
            'prices.weekend.*' => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);
        $turf = $prices->mainTurfId();
        $changed = 0;
        try {
            foreach (['weekday', 'weekend'] as $type) {
                foreach (($data['prices'][$type] ?? []) as $slot => $price) {
                    $changed += $prices->set($request->user(), $turf, $type, (int) $slot, (int) $price) ? 1 : 0;
                }
            }
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['prices' => $e->getMessage()]);
        }

        return back()->with('status', $changed ? "{$changed} price(s) changed. Bookings already made keep their old price." : 'No price was different.');
    }
}
