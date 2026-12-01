<?php

namespace App\Http\Controllers;

use App\Services\Finance\FinanceService;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, BusinessClock $clock, FinanceService $finance, PermissionService $perm): View
    {
        $now = $clock->now();
        $f = $perm->can($request->user(), 'report.daily') ? $finance->day($clock->today()) : null;

        return view('dashboard', [
            'f' => $f,
            'today' => $clock->today(),
            'slotNow' => $clock->slotNumberAt($now),
            'labels' => $clock->slotLabels($clock->slotNumberAt($now)),
        ]);
    }
}
