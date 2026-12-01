<?php

namespace App\Http\Controllers;

use App\Services\Ops\MaintenanceService;
use App\Support\BusinessClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MaintenanceController extends Controller
{
    public function index(MaintenanceService $m, BusinessClock $clock): View
    {
        return view('admin.maintenance', ['blocks' => $m->upcoming(), 'today' => $clock->today()]);
    }

    public function block(Request $request, MaintenanceService $m): RedirectResponse
    {
        $d = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'reason' => ['required', 'string', 'max:255']]);
        $r = $m->blockDay($request->user(), $d['date'], $d['reason']);
        $msg = "{$r['blocked']} slots blocked, ".count($r['conflicts']).' conflicts'.($r['ended'] ? ", {$r['ended']} already ended" : '').'.';

        return back()->with('status', $msg);
    }

    public function release(Request $request, MaintenanceService $m, int $id, int $slot): RedirectResponse
    {
        $m->releaseSlot($request->user(), $id, $slot);

        return back()->with('status', "Slot {$slot} is free again.");
    }

    public function releaseAll(Request $request, MaintenanceService $m, int $id): RedirectResponse
    {
        $n = $m->releaseAll($request->user(), $id);

        return back()->with('status', "{$n} slot(s) released.");
    }

    public function retry(Request $request, MaintenanceService $m, int $id, int $slot): RedirectResponse
    {
        return back()->with('status', $m->retryConflict($request->user(), $id, $slot) ? "Slot {$slot} is blocked now." : "Slot {$slot} is still booked or held.");
    }
}
