<?php

namespace App\Services\Finance;

use App\Services\Booking\Money;
use Illuminate\Support\Facades\DB;

/**
 * The figures of PRD §3.12, kept SEPARATE. Everything is summed from the payment / refund / expense rows, never from cached totals.
 * Days are the regular calendar day, 00:00-24:00 Asia/Dhaka (R20); timestamps are stored in Dhaka time.
 *  - booking sales value: confirmed bookings by their match date (the full total, even if only partly paid)
 *  - booking collections: payments by the day the money was received (voided bookings included: the money WAS received)
 *  - booking outstanding: what confirmed bookings of those dates still owe
 *  - retail sales / collections: completed shop sales (one payment each)
 *  - refunds: money handed back inside a void, by the void day. A refund is NOT an expense.
 *  - expenses: not voided, by their date
 *  - kept from voided bookings: paid - refunded, by the void day (so every collected taka is explained)
 *  - physical cash and digital totals per method
 */
class FinanceService
{
    /** @return array<string,int> method => 0 */
    private function zero(): array
    {
        return array_fill_keys(Money::METHODS, 0);
    }

    private function perMethod(string $table, string $dateColumn, string $from, string $to, string $amount = 'amount', ?callable $extra = null): array
    {
        $q = DB::table($table)->whereBetween($dateColumn, ["{$from} 00:00:00", "{$to} 23:59:59"]);
        if ($extra) {
            $extra($q);
        }

        return array_merge($this->zero(), array_map('intval', $q->selectRaw("method, SUM({$amount}) AS s")->groupBy('method')->pluck('s', 'method')->all()));
    }

    /**
     * @return array<string,mixed>
     */
    public function figures(string $from, string $to): array
    {
        $collected = $this->perMethod('booking_payments', 'received_at', $from, $to);
        $shop = $this->perMethod('retail_payments', 'received_at', $from, $to, 'amount', fn ($q) => $q->whereIn('retail_sale_id', DB::table('retail_sales')->where('status', 'completed')->select('id')));
        $refunded = $this->perMethod('refunds', 'refunded_at', $from, $to);
        $spent = $this->perMethod('expenses', 'spent_at', $from, $to, 'amount', fn ($q) => $q->whereNull('voided_at'));

        $live = DB::table('bookings')->where('status', 'confirmed')->whereBetween('slot_date', [$from, $to]);
        $bookingSales = (int) (clone $live)->sum('total');
        $bookingCount = (clone $live)->count();
        $outstanding = (int) (clone $live)->selectRaw('COALESCE(SUM(CAST(total AS SIGNED) - (CAST(paid_total AS SIGNED) - CAST(refunded_total AS SIGNED))), 0) AS d')->value('d');
        $voidedCount = DB::table('bookings')->where('status', 'voided')->whereBetween('slot_date', [$from, $to])->count();
        $kept = (int) DB::table('booking_voids')->join('bookings', 'bookings.id', '=', 'booking_voids.booking_id')
            ->whereBetween('booking_voids.created_at', ["{$from} 00:00:00", "{$to} 23:59:59"])
            ->selectRaw('COALESCE(SUM(CAST(bookings.paid_total AS SIGNED) - CAST(bookings.refunded_total AS SIGNED)), 0) AS k')->value('k');

        $sales = DB::table('retail_sales')->where('status', 'completed')->whereBetween('sold_at', ["{$from} 00:00:00", "{$to} 23:59:59"]);
        $retailSales = (int) (clone $sales)->sum('total');
        $retailCount = (clone $sales)->count();

        $moves = DB::table('cash_movements')->whereBetween('cash_date', [$from, $to])->selectRaw('type, SUM(amount) AS s')->groupBy('type')->pluck('s', 'type');
        $removed = (int) ($moves['removed'] ?? 0);
        $added = (int) ($moves['added'] ?? 0);

        $cashIn = $collected['cash'] + $shop['cash'];
        $digital = [];
        foreach (array_diff(Money::METHODS, ['cash']) as $m) {
            $digital[$m] = ['collected' => $collected[$m], 'shop' => $shop[$m], 'refunded' => $refunded[$m], 'spent' => $spent[$m], 'net' => $collected[$m] + $shop[$m] - $refunded[$m] - $spent[$m]];
        }

        return [
            'from' => $from, 'to' => $to,
            'booking_sales' => $bookingSales, 'booking_count' => $bookingCount, 'voided_count' => $voidedCount,
            'booking_collections' => array_sum($collected), 'booking_collections_by_method' => $collected,
            'booking_outstanding' => $outstanding,
            'retail_sales' => $retailSales, 'retail_count' => $retailCount,
            'retail_collections' => array_sum($shop), 'retail_collections_by_method' => $shop,
            'refunds' => array_sum($refunded), 'refunds_by_method' => $refunded,
            'expenses' => array_sum($spent), 'expenses_by_method' => $spent,
            'kept_from_voided' => $kept,
            'cash' => ['booking_cash' => $collected['cash'], 'shop_cash' => $shop['cash'], 'cash_in' => $cashIn, 'expenses' => $spent['cash'], 'refunds' => $refunded['cash'], 'removed' => $removed, 'added' => $added,
                'net' => $cashIn - $spent['cash'] - $refunded['cash'] - $removed + $added],
            'digital' => $digital,
            'collection' => array_sum($collected) + array_sum($shop) - array_sum($refunded),   // "Today's collection": money received minus refunds given (R19)
        ];
    }

    public function day(string $date): array
    {
        return $this->figures($date, $date);
    }

    /** The day's cash flow for the drawer formula (only method = cash counts). */
    public function cashFlow(string $date): array
    {
        return $this->day($date)['cash'];
    }
}
