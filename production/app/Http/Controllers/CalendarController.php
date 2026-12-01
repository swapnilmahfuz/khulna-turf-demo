<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\Booking\SlotService;
use App\Services\PermissionService;
use App\Services\Settings;
use App\Support\BusinessClock;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CalendarController extends Controller
{
    public function index(Request $request, SlotService $slots, BusinessClock $clock, PermissionService $perm, Settings $settings): View
    {
        $today = $clock->today();
        $date = (string) $request->query('date', $today);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : $today;
        $max = $perm->can($request->user(), 'booking.book_far') ? null : $clock->addDays($today, (int) $settings->get('staff_advance_days'));
        $date = max($today, $date);
        if ($max !== null && $date > $max) {
            $date = $max;
        }
        $list = $slots->forDate($date, $request->user()->id);

        return view('calendar', [
            'date' => $date, 'today' => $today, 'max' => $max, 'slots' => $list, 'summary' => $slots->summary($list),
            'bookings' => Booking::query()->where('slot_date', $date)->orderBy('slot_no')->orderBy('id')->get(),
            'canBook' => $perm->can($request->user(), 'booking.create'),
        ]);
    }
}
