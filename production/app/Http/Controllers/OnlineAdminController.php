<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Services\Online\OnlineBookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Staff and Owner see the online payments and the "refund due" list; only the Owner marks a refund as paid. */
class OnlineAdminController extends Controller
{
    public function index(): View
    {
        return view('admin.online', [
            'dues' => DB::table('online_refund_dues')->orderByRaw("status = 'done'")->orderByDesc('id')->limit(100)->get(),
            'rows' => DB::table('online_checkouts')->leftJoin('bookings', 'bookings.id', '=', 'online_checkouts.booking_id')->orderByDesc('online_checkouts.id')->limit(100)
                ->get(['online_checkouts.*', 'bookings.code as booking_code']),
        ]);
    }

    public function refunded(Request $request, int $id, OnlineBookingService $online): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:100']]);
        try {
            $online->markRefunded($request->user(), $id, $data['reference']);
        } catch (BookingException $e) {
            return back()->withErrors(['reference' => $e->getMessage()]);
        }

        return back()->with('status', 'Marked as paid back.');
    }
}
