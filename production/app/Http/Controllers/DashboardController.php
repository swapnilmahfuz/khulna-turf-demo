<?php

namespace App\Http\Controllers;

use App\Support\BusinessClock;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(BusinessClock $clock): View
    {
        $now = $clock->now();

        return view('dashboard', [
            'today' => $clock->today(),
            'slotNow' => $clock->slotNumberAt($now),
            'labels' => $clock->slotLabels($clock->slotNumberAt($now)),
        ]);
    }
}
