<?php

namespace App\Http\Controllers;

use App\Services\Finance\ExportService;
use App\Services\Finance\FinanceService;
use App\Services\Finance\ReportService;
use App\Support\BusinessClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ReportController extends Controller
{
    private function date(Request $request, BusinessClock $clock): string
    {
        $d = (string) $request->query('date', $request->input('date', $clock->today()));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && $d <= $clock->today() ? $d : $clock->today();
    }

    public function daily(Request $request, ReportService $reports, BusinessClock $clock): View
    {
        $date = $this->date($request, $clock);

        return view('reports.daily', ['date' => $date, 'saved' => $reports->last($date), 'today' => $clock->today()]);
    }

    public function generate(Request $request, ReportService $reports, BusinessClock $clock): RedirectResponse
    {
        $date = $this->date($request, $clock);
        $reports->generate($request->user(), $date);

        return redirect()->route('reports.daily', ['date' => $date])->with('status', 'The daily report was generated.');
    }

    public function index(Request $request, FinanceService $finance, BusinessClock $clock): View
    {
        [$from, $to] = $this->range($request, $clock);

        return view('reports.index', ['f' => $finance->figures($from, $to), 'from' => $from, 'to' => $to, 'types' => ExportService::TYPES]);
    }

    public function csv(Request $request, ExportService $export, BusinessClock $clock): Response
    {
        [$from, $to] = $this->range($request, $clock);
        $type = (string) $request->query('type');
        abort_unless(in_array($type, ExportService::TYPES, true), 404);

        return response($export->csv($type, $from, $to), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$type}-{$from}-to-{$to}.csv\""]);
    }

    /** @return array{0:string,1:string} */
    private function range(Request $request, BusinessClock $clock): array
    {
        $re = '/^\d{4}-\d{2}-\d{2}$/';
        $today = $clock->today();
        $to = (string) $request->query('to', $today);
        $from = (string) $request->query('from', $clock->addDays($today, -6));
        $to = preg_match($re, $to) ? $to : $today;
        $from = preg_match($re, $from) ? $from : $clock->addDays($today, -6);
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $from = max($from, $clock->addDays($to, -366));   // at most a year at a time

        return [$from, $to];
    }
}
