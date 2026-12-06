<?php

namespace App\Http\Controllers;

use App\Services\Booking\SlotService;
use App\Services\Finance\FinanceService;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, BusinessClock $clock, FinanceService $finance, PermissionService $perm, SlotService $slots): View
    {
        $now = $clock->now();
        $today = $clock->today();
        $canMoney = $perm->can($request->user(), 'report.daily');
        $canBook = $perm->can($request->user(), 'booking.view');
        $tab = (string) $request->query('tab', 'today');
        $tab = in_array($tab, ['today', 'upcoming', 'money'], true) ? $tab : 'today';
        if ($tab === 'money' && ! $canMoney) {
            $tab = 'today';
        }
        $data = ['tab' => $tab, 'canMoney' => $canMoney, 'canBook' => $canBook, 'today' => $today, 'slotNow' => $clock->slotNumberAt($now), 'labels' => $clock->slotLabels($clock->slotNumberAt($now))];

        if ($canBook) {
            // TODAY: what happens on the pitch today, and what was sold today (two different things)
            $summary = $slots->summary($slots->forDate($today, $request->user()->id));
            $dayStart = $today.' 00:00:00';
            $dayEnd = $clock->addDays($today, 1).' 00:00:00';
            $madeToday = DB::table('bookings')->where('status', 'confirmed')->where('created_at', '>=', $dayStart)->where('created_at', '<', $dayEnd);
            $data['today_stats'] = [
                'slots_booked' => $summary['booked'], 'slots_free' => $summary['available'], 'slots_reserved' => $summary['reserved'], 'slots_total' => $summary['total'], 'slots_ended' => $summary['ended'],
                'made_today' => (clone $madeToday)->count(),
                'made_today_for_today' => (clone $madeToday)->where('slot_date', $today)->count(),
                'made_today_for_later' => (clone $madeToday)->where('slot_date', '>', $today)->count(),
            ];
            // UPCOMING: bookings for days after today
            $future = DB::table('bookings')->where('status', 'confirmed')->where('slot_date', '>', $today);
            $week = $clock->addDays($today, 7);
            $dueSql = 'SUM(GREATEST(0, CAST(total AS SIGNED) - (CAST(paid_total AS SIGNED) - CAST(refunded_total AS SIGNED))))';
            $data['upcoming'] = [
                'count' => (clone $future)->count(),
                'next7' => (clone $future)->where('slot_date', '<=', $week)->count(),
                'due' => (int) ((clone $future)->selectRaw("$dueSql as d")->value('d') ?? 0),
                'reserved' => (int) DB::table('slot_reservations')->where('status', 'active')->where('slot_date', '>', $today)->count(),
                'days' => (clone $future)->where('slot_date', '<=', $week)->selectRaw("slot_date, COUNT(*) as n, $dueSql as due")->groupBy('slot_date')->orderBy('slot_date')->get(),
            ];
        }
        $data['f'] = $canMoney ? $finance->day($today) : null;

        return view('dashboard', $data);
    }
}
