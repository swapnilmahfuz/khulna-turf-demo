<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class VerifyController extends Controller
{
    /** PUBLIC. A stranger sees only code, date, slot and status. A logged-in Staff/Owner (qr.full) also sees everything and the entry button. */
    public function show(Request $request, string $token, PermissionService $perm, BusinessClock $clock): View
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{32}$/', $token) === 1, 404);
        $b = Booking::query()->where('verify_token', $token)->firstOrFail();
        $user = Auth::user();
        $full = $user !== null && $perm->can($user, 'qr.full');
        $status = $b->isVoided() ? 'Void' : ($b->due > 0 ? 'Balance due' : 'Fully paid');

        return view('verify.show', ['b' => $b, 'full' => $full, 'status' => $status, 'labels' => $clock->slotLabels($b->slot_no), 'canEnter' => $user !== null && $perm->can($user, 'entry.authorize')]);
    }

    /** Staff / Owner "Verify QR": type or paste the booking code, the token, or the whole QR address. */
    public function form(): View
    {
        return view('verify.form');
    }

    public function lookup(Request $request): RedirectResponse
    {
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'max:200']])['q']);
        if (preg_match('/([A-Za-z0-9]{32})\s*$/', $q, $m) && Booking::query()->where('verify_token', $m[1])->exists()) {
            return redirect()->route('verify.public', $m[1]);
        }
        $b = Booking::query()->where('code', strtoupper($q))->first();
        if ($b === null) {
            return back()->withInput()->withErrors(['q' => 'No booking was found for that code.']);
        }

        return redirect()->route('verify.public', $b->verify_token);
    }
}
