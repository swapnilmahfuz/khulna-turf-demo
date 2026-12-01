<?php

namespace App\Services\Finance;

use App\Exceptions\BookingException;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use App\Support\Retry;
use Illuminate\Support\Facades\DB;

/**
 * The daily report (R23): one saved snapshot per date. Generated any number of times a day by Staff or Owner;
 * each run REPLACES the previous snapshot and counts up. Reopening shows exactly what was generated (never recomputed).
 */
class ReportService
{
    public function __construct(private FinanceService $finance, private CashService $cash, private BusinessClock $clock, private Audit $audit, private PermissionService $permissions) {}

    /** Build the report of a date from the current figures. */
    public function build(string $date): array
    {
        $f = $this->finance->day($date);
        $e = $this->cash->expected($date);
        $checks = $this->cash->checks($date);
        $last = $checks === [] ? null : end($checks);
        $expenses = DB::table('expenses')->join('expense_categories', 'expense_categories.id', '=', 'expenses.category_id')
            ->whereBetween('expenses.spent_at', ["{$date} 00:00:00", "{$date} 23:59:59"])->whereNull('expenses.voided_at')->orderBy('expenses.id')
            ->get(['expenses.description', 'expense_categories.name as category', 'expenses.method', 'expenses.amount'])->map(fn ($x) => (array) $x)->all();

        return [
            'date' => $date,
            'booking_sales' => $f['booking_sales'], 'booking_count' => $f['booking_count'], 'voided_count' => $f['voided_count'],
            'booking_collections' => $f['booking_collections'], 'booking_outstanding' => $f['booking_outstanding'],
            'retail_sales' => $f['retail_sales'], 'retail_count' => $f['retail_count'], 'retail_collections' => $f['retail_collections'],
            'refunds' => $f['refunds'], 'expenses' => $f['expenses'], 'kept_from_voided' => $f['kept_from_voided'], 'collection' => $f['collection'],
            'cash' => ['opening' => $e['opening'], 'opening_source' => $e['opening_source'], 'booking_cash' => $e['booking_cash'], 'shop_cash' => $e['shop_cash'], 'expenses' => $e['expenses'], 'refunds' => $e['refunds'], 'removed' => $e['removed'], 'added' => $e['added'], 'expected' => $e['expected']],
            'digital' => $f['digital'],
            'expense_list' => $expenses,
            'check' => $last === null ? null : ['expected' => (int) $last['expected_cash'], 'counted' => (int) $last['counted_cash'], 'difference' => (int) $last['difference'], 'verdict' => $last['verdict'], 'direction' => $last['direction'], 'by' => $last['by'], 'at' => $last['performed_at']],
            'check_count' => count($checks),
        ];
    }

    public static function signature(array $report): string
    {
        unset($report['generated_at'], $report['generated_by'], $report['times_generated']);

        // MySQL's JSON column re-orders object keys, MariaDB keeps them: sort every level so both give the same signature
        $sort = function (array $a) use (&$sort): array {
            ksort($a);

            return array_map(fn ($v) => is_array($v) ? $sort($v) : $v, $a);
        };

        return md5(json_encode($sort($report)));
    }

    /** Generate and keep the report of a date (replacing the previous one). */
    public function generate(User $user, string $date): array
    {
        abort_unless($this->permissions->can($user, 'report.daily'), 403);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > $this->clock->today()) {
            throw BookingException::invalid($date > $this->clock->today() ? 'You cannot make a report for a future date.' : 'Choose a valid date.');
        }
        $turf = Turf::main()->id;

        return Retry::onConflict(fn () => DB::transaction(function () use ($user, $date, $turf) {
            $row = DB::table('daily_reports')->where(['turf_id' => $turf, 'report_date' => $date])->lockForUpdate()->first();
            $report = $this->build($date);
            $now = $this->clock->now()->format('Y-m-d H:i:s');
            $times = ($row->times_generated ?? 0) + 1;
            $data = ['snapshot' => json_encode($report), 'generated_by' => $user->id, 'generated_at' => $now, 'times_generated' => $times, 'updated_at' => now()];
            if ($row === null) {
                DB::table('daily_reports')->insert($data + ['turf_id' => $turf, 'report_date' => $date, 'created_at' => now()]);
            } else {
                DB::table('daily_reports')->where('id', $row->id)->update($data);
            }
            $this->audit->record('report.generate', ['daily_report', $row->id ?? 0], null, ['date' => $date, 'times' => $times], $user);

            return $this->last($date);
        }));
    }

    /** The saved report of a date exactly as generated, with a flag saying whether the figures changed since. Null if never generated. */
    public function last(string $date): ?array
    {
        $row = DB::table('daily_reports')->where(['turf_id' => Turf::main()->id, 'report_date' => $date])->first();
        if ($row === null) {
            return null;
        }
        $snapshot = json_decode($row->snapshot, true);

        return [
            'report' => $snapshot, 'times_generated' => (int) $row->times_generated, 'generated_at' => $row->generated_at,
            'generated_by' => ucfirst((string) DB::table('users')->where('id', $row->generated_by)->value('role')),
            'outdated' => self::signature($snapshot) !== self::signature($this->build($date)),
        ];
    }
}
