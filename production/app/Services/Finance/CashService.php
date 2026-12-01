<?php

namespace App\Services\Finance;

use App\Exceptions\BookingException;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\PermissionService;
use App\Services\Settings;
use App\Support\BusinessClock;
use App\Support\Retry;
use Illuminate\Support\Facades\DB;

/**
 * Daily cash check by calendar date (R21-R23): no cash sessions. Staff and Owner can do exactly the same here.
 * Expected = opening + cash in - cash expenses - cash refunds - cash removed + cash added. Only method = cash counts.
 * Difference = counted - expected. 0 Match; 1..±100 Tolerance; more Mismatch. Every save and every adjustment is kept (append-only).
 */
class CashService
{
    public const DENOMS = [1000, 500, 200, 100, 50, 20, 10, 5];

    public function __construct(private FinanceService $finance, private BusinessClock $clock, private Audit $audit, private PermissionService $permissions, private Settings $settings) {}

    /** @return array{amount:int,source:string} */
    public function opening(string $date): array
    {
        $o = DB::table('cash_openings')->where('cash_date', $date)->first();
        if ($o !== null) {
            return ['amount' => (int) $o->amount, 'source' => 'Set by '.$this->who((int) $o->set_by)];
        }
        $prev = DB::table('cash_reconciliations')->where('cash_date', '<', $date)->orderByDesc('cash_date')->orderByDesc('performed_at')->orderByDesc('id')->first();

        return $prev ? ['amount' => (int) $prev->counted_cash, 'source' => "Counted cash of {$prev->cash_date}"] : ['amount' => 0, 'source' => 'No earlier count'];
    }

    /** @return array<string,mixed> */
    public function expected(string $date): array
    {
        $this->assertDate($date);
        $f = $this->finance->cashFlow($date);
        $op = $this->opening($date);

        return $f + ['opening' => $op['amount'], 'opening_source' => $op['source'], 'expected' => $op['amount'] + $f['cash_in'] - $f['expenses'] - $f['refunds'] - $f['removed'] + $f['added']];
    }

    public static function total(array $denoms, int|string $others = 0): int
    {
        $sum = 0;
        foreach (self::DENOMS as $d) {
            $q = $denoms[$d] ?? $denoms[(string) $d] ?? 0;
            $q = is_string($q) && $q === '' ? 0 : $q;
            if (is_string($q) && preg_match('/^\d{1,6}$/', $q)) {
                $q = (int) $q;
            }
            if (! is_int($q) || $q < 0) {
                throw BookingException::invalid("The number of ৳{$d} notes must be a whole number, 0 or more.");
            }
            $sum += $d * $q;
        }
        $o = is_string($others) ? ($others === '' ? 0 : (preg_match('/^\d{1,9}$/', $others) ? (int) $others : -1)) : $others;
        if (! is_int($o) || $o < 0) {
            throw BookingException::invalid('Others (coins / loose cash) must be a whole number of taka, 0 or more.');
        }

        return $sum + $o;
    }

    public function verdict(int $difference): string
    {
        $tolerance = (int) $this->settings->get('cash_tolerance');

        return $difference === 0 ? 'match' : (abs($difference) <= $tolerance ? 'tolerance' : 'mismatch');
    }

    public function direction(int $difference): string
    {
        return $difference === 0 ? 'none' : ($difference < 0 ? 'short' : 'over');
    }

    /** Save a count of the drawer for a date. Every save is kept; the newest is the current one. */
    public function count(User $user, string $date, array $denoms, int|string $others = 0, ?string $note = null): int
    {
        abort_unless($this->permissions->can($user, 'cash.count'), 403);
        $this->assertDate($date);
        $this->assertNotFuture($date);
        $counted = self::total($denoms, $others);
        $normalized = [];
        foreach (self::DENOMS as $d) {
            $q = $denoms[$d] ?? $denoms[(string) $d] ?? 0;
            $normalized[(string) $d] = (int) ($q === '' ? 0 : $q);
        }
        $othersInt = (int) ($others === '' ? 0 : $others);

        return DB::transaction(function () use ($user, $date, $counted, $normalized, $othersInt, $note) {
            $e = $this->expected($date);
            $diff = $counted - $e['expected'];
            $id = DB::table('cash_reconciliations')->insertGetId([
                'turf_id' => Turf::main()->id, 'cash_date' => $date, 'expected_cash' => $e['expected'], 'counted_cash' => $counted,
                'denominations' => json_encode($normalized), 'others' => $othersInt, 'difference' => $diff,
                'verdict' => $this->verdict($diff), 'direction' => $this->direction($diff),
                'breakdown' => json_encode(['opening' => $e['opening'], 'booking_cash' => $e['booking_cash'], 'shop_cash' => $e['shop_cash'], 'expenses' => $e['expenses'], 'refunds' => $e['refunds'], 'removed' => $e['removed'], 'added' => $e['added']]),
                'note' => $note === null ? null : mb_substr(trim($note), 0, 255), 'performed_by' => $user->id, 'performed_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record('cash.count', ['cash_reconciliation', $id], null, ['date' => $date, 'expected' => $e['expected'], 'counted' => $counted, 'difference' => $diff], $user);

            return $id;
        }, 3);
    }

    /** Cash taken out (savings, Owner transfer, bank deposit) or added (float), with a reason. Append-only: fix a mistake with an opposite entry. */
    public function addMovement(User $user, string $date, string $type, int|string $amount, string $reason): int
    {
        abort_unless($this->permissions->can($user, 'cash.adjust'), 403);
        $this->assertDate($date);
        $this->assertNotFuture($date);
        if (! in_array($type, ['removed', 'added'], true)) {
            throw BookingException::invalid('Choose cash taken out or added.');
        }
        $n = is_int($amount) ? $amount : ((is_string($amount) && preg_match('/^\d{1,9}$/', trim($amount))) ? (int) trim($amount) : 0);
        if ($n < 1) {
            throw BookingException::invalid('The amount must be a whole number of taka, at least ৳1.');
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw BookingException::invalid('Write the reason (up to 255 characters).');
        }

        return DB::transaction(function () use ($user, $date, $type, $n, $reason) {
            $id = DB::table('cash_movements')->insertGetId(['turf_id' => Turf::main()->id, 'cash_date' => $date, 'type' => $type, 'amount' => $n, 'reason' => $reason, 'user_id' => $user->id, 'created_at' => now()]);
            $this->audit->record('cash.move', ['cash_movement', $id], null, ['date' => $date, 'type' => $type, 'amount' => $n, 'reason' => $reason], $user);

            return $id;
        }, 3);
    }

    /** Override the starting cash of a date (Staff or Owner). */
    public function setOpening(User $user, string $date, int|string $amount): void
    {
        abort_unless($this->permissions->can($user, 'cash.opening'), 403);
        $this->assertDate($date);
        $this->assertNotFuture($date);
        $n = is_int($amount) ? $amount : ((is_string($amount) && preg_match('/^\d{1,9}$/', trim($amount))) ? (int) trim($amount) : -1);
        if ($n < 0) {
            throw BookingException::invalid('Starting cash must be a whole number of taka, 0 or more.');
        }
        Retry::onConflict(fn () => DB::transaction(function () use ($user, $date, $n) {
            $turf = Turf::main()->id;
            $before = DB::table('cash_openings')->where(['turf_id' => $turf, 'cash_date' => $date])->value('amount');
            $set = ['amount' => $n, 'set_by' => $user->id, 'set_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'updated_at' => now()];
            DB::table('cash_openings')->updateOrInsert(['turf_id' => $turf, 'cash_date' => $date], $set + ['created_at' => now()]);
            $this->audit->record('cash.opening', ['cash_opening', 0], ['date' => $date, 'amount' => $before], ['date' => $date, 'amount' => $n], $user);
        }));
    }

    /** All saves of a date, oldest first (the last one is the current check). */
    public function checks(string $date): array
    {
        return DB::table('cash_reconciliations')->where('cash_date', $date)->orderBy('performed_at')->orderBy('id')->get()
            ->map(fn ($r) => (array) $r + ['by' => $this->who((int) $r->performed_by), 'denominations_decoded' => json_decode($r->denominations, true)])->all();
    }

    public function movements(string $date): array
    {
        return DB::table('cash_movements')->where('cash_date', $date)->orderBy('id')->get()->map(fn ($m) => (array) $m + ['by' => $this->who((int) $m->user_id)])->all();
    }

    private function who(int $userId): string
    {
        return ucfirst((string) DB::table('users')->where('id', $userId)->value('role'));
    }

    private function assertDate(string $date): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || date('Y-m-d', strtotime($date)) !== $date) {
            throw BookingException::invalid('Choose a valid date.');
        }
    }

    private function assertNotFuture(string $date): void
    {
        if ($date > $this->clock->today()) {
            throw BookingException::futureDate();
        }
    }
}
