<?php

namespace App\Http\Controllers;

use App\Services\Finance\CashService;
use App\Services\Finance\ReportService;
use App\Services\Settings;
use App\Support\BusinessClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CashController extends Controller
{
    public function index(Request $request, CashService $cash, ReportService $reports, BusinessClock $clock, Settings $settings): View
    {
        $today = $clock->today();
        $date = (string) $request->query('date', $today);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && $date <= $today ? $date : $today;
        $checks = $cash->checks($date);

        return view('cash.index', [
            'date' => $date, 'today' => $today, 'e' => $cash->expected($date), 'checks' => $checks, 'current' => $checks === [] ? null : end($checks),
            'moves' => $cash->movements($date), 'denoms' => CashService::DENOMS, 'tolerance' => $settings->get('cash_tolerance'),
            'report' => $reports->last($date),
        ]);
    }

    public function count(Request $request, CashService $cash): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'n' => ['nullable', 'array'], 'n.*' => ['nullable', 'string', 'max:6'], 'others' => ['nullable', 'string', 'max:9'], 'note' => ['nullable', 'string', 'max:255']]);
        $cash->count($request->user(), $data['date'], $data['n'] ?? [], $data['others'] ?? 0, $data['note'] ?? null);

        return redirect()->route('cash', ['date' => $data['date']])->with('status', 'The cash count was saved.');
    }

    public function move(Request $request, CashService $cash): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'type' => ['required', 'string', 'max:10'], 'amount' => ['required', 'string', 'max:9'], 'reason' => ['required', 'string', 'max:255']]);
        $cash->addMovement($request->user(), $data['date'], $data['type'], $data['amount'], $data['reason']);

        return redirect()->route('cash', ['date' => $data['date']])->with('status', 'Saved.');
    }

    public function opening(Request $request, CashService $cash): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'amount' => ['required', 'string', 'max:9']]);
        $cash->setOpening($request->user(), $data['date'], $data['amount']);

        return redirect()->route('cash', ['date' => $data['date']])->with('status', 'Starting cash saved.');
    }
}
