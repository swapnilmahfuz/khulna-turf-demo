<?php

namespace App\Services\Reports;

use App\Support\BusinessClock;
use App\Support\Fmt;
use App\Support\XlsxWriter;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The Owner's register: every booking, payment, refund, reserved slot, shop sale, expense and cash entry in one clean Excel file (R55).
 * It is the Owner's own copy of the operating data: if the website or its database is ever lost, this file is what is left.
 * Whole taka only. Read-only: it never changes anything.
 */
class RegisterExport
{
    private const METHODS = ['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'card' => 'Card', 'bank_other' => 'Bank / other', 'online' => 'Online'];

    public function __construct(private BusinessClock $clock) {}

    private function method(?string $m): string
    {
        return self::METHODS[$m] ?? (string) $m;
    }

    private function when(mixed $v): string
    {
        return $v === null || $v === '' ? '' : Carbon::parse($v)->format('Y-m-d g:i a');   // sorts by day, reads in am/pm
    }

    /** @return string the .xlsx file contents */
    public function build(): string
    {
        $x = new XlsxWriter;
        $slot = fn (int $n) => $this->clock->slotLabels($n)['range'];
        $users = DB::table('users')->pluck('name', 'id');

        $bookings = DB::table('bookings')->orderBy('slot_date')->orderBy('slot_no')->orderBy('id')->get();
        $codes = $bookings->pluck('code', 'id');
        $names = $bookings->pluck('customer_name_snapshot', 'id');

        // ---- Summary ----
        $active = $bookings->where('status', 'confirmed');
        $sales = (int) $active->sum('total');
        $paid = (int) $active->sum('paid_total');
        $refunded = (int) $bookings->sum('refunded_total');
        $x->sheet('Summary')->widths([34, 22, 60]);
        $x->row([['Khulna Turf · Booking register', XlsxWriter::TITLE]], 30);
        $x->row([['Generated '.Fmt::dateTime($this->clock->now()).' (Dhaka time). Amounts are in whole taka.', XlsxWriter::NOTE]]);
        $x->row([]);
        $line = fn (string $label, int|string $v, string $note = '', bool $money = false) => $x->row([[$label, XlsxWriter::LABEL], [$v, $money && is_int($v) ? XlsxWriter::BOLDMONEY : XlsxWriter::TOTALT], [$note, XlsxWriter::NOTE]]);
        $line('Bookings in total', $bookings->count(), 'Every booking ever made, including cancelled ones.');
        $line('Confirmed bookings', $active->count());
        $line('Voided (cancelled) bookings', $bookings->where('status', 'voided')->count());
        $line('Sales value (confirmed)', $sales, 'Price after discount, not all collected yet.', true);
        $line('Money collected on bookings', (int) DB::table('booking_payments')->sum('amount'), 'All payments received (before refunds).', true);
        $line('Refunds paid', (int) DB::table('refunds')->sum('amount'), '', true);
        $line('Still to collect on confirmed bookings', max(0, $sales - ($paid - (int) $active->sum('refunded_total'))), '', true);
        $line('Shop sales (completed)', (int) DB::table('retail_sales')->where('status', 'completed')->sum('total'), '', true);
        $line('Expenses (not cancelled)', (int) DB::table('expenses')->whereNull('voided_at')->sum('amount'), '', true);
        $line('Slots reserved right now', (int) DB::table('slot_reservations')->where('status', 'active')->count(), 'Kept for a customer without payment.');
        $x->row([]);
        $x->row([['Sheets in this file', XlsxWriter::LABEL], ['', XlsxWriter::LABEL], ['', XlsxWriter::LABEL]]);
        foreach (['Daily summary' => 'One line per day: what came in, what went out.', 'Bookings' => 'Every booking with its money.', 'Payments' => 'Every payment taken on a booking.', 'Refunds and voids' => 'Cancelled bookings and refunds paid.', 'Reserved slots' => 'Slots kept for customers.', 'Shop sales' => 'Shop (POS) sales.', 'Expenses' => 'Money spent.', 'Cash counts' => 'Each drawer count and its result.', 'Cash in-out' => 'Cash taken out or added.'] as $k => $v) {
            $x->row([[$k, XlsxWriter::T], [$v, XlsxWriter::NOTE]]);
        }

        // ---- Daily summary ----
        $days = [];
        $bump = function (string $d, string $k, int $n) use (&$days) {
            $days[$d] ??= ['made' => 0, 'played' => 0, 'booking_in' => 0, 'refund' => 0, 'shop' => 0, 'expense' => 0];
            $days[$d][$k] += $n;
        };
        foreach ($bookings as $b) {
            $bump(substr((string) $b->created_at, 0, 10), 'made', 1);
            if ($b->status === 'confirmed') {
                $bump(substr((string) $b->slot_date, 0, 10), 'played', 1);
            }
        }
        foreach (DB::table('booking_payments')->selectRaw('DATE(received_at) d, SUM(amount) a')->groupBy('d')->get() as $r) {
            $bump($r->d, 'booking_in', (int) $r->a);
        }
        foreach (DB::table('refunds')->selectRaw('DATE(refunded_at) d, SUM(amount) a')->groupBy('d')->get() as $r) {
            $bump($r->d, 'refund', (int) $r->a);
        }
        foreach (DB::table('retail_payments as p')->join('retail_sales as s', 's.id', '=', 'p.retail_sale_id')->where('s.status', 'completed')->selectRaw('DATE(p.received_at) d, SUM(p.amount) a')->groupBy('d')->get() as $r) {
            $bump($r->d, 'shop', (int) $r->a);
        }
        foreach (DB::table('expenses')->whereNull('voided_at')->selectRaw('DATE(spent_at) d, SUM(amount) a')->groupBy('d')->get() as $r) {
            $bump($r->d, 'expense', (int) $r->a);
        }
        krsort($days);
        $x->sheet('Daily summary')->table(['Date', 'Bookings made', 'Matches played', 'Booking money in', 'Refunds paid', 'Shop money in', 'Expenses', 'Net for the day'],
            array_map(fn ($d, $v) => [$d, $v['made'], $v['played'], $v['booking_in'], $v['refund'], $v['shop'], $v['expense'], $v['booking_in'] - $v['refund'] + $v['shop'] - $v['expense']], array_keys($days), array_values($days)),
            ['c', 'c', 'c', 'm', 'm', 'm', 'm', 'm']);

        // ---- Bookings ----
        $x->sheet('Bookings')->table(['Code', 'Match date', 'Slot', 'Customer', 'Mobile', 'Price', 'Discount', 'Total', 'Paid', 'Refunded', 'Due', 'Status', 'Booked', 'Made on', 'Made by', 'Entered'],
            $bookings->map(function ($b) use ($slot, $users) {
                $void = $b->status === 'voided';

                return [$b->code, substr((string) $b->slot_date, 0, 10), $slot((int) $b->slot_no), $b->customer_name_snapshot, $b->customer_mobile_snapshot, (int) $b->base_price, (int) $b->discount_amount, (int) $b->total, (int) $b->paid_total, (int) $b->refunded_total,
                    $void ? 0 : max(0, (int) $b->total - ((int) $b->paid_total - (int) $b->refunded_total)), $void ? 'VOIDED' : 'Confirmed', $b->source === 'online' ? 'Online' : 'At the turf', $this->when($b->created_at), $users[$b->created_by] ?? '', $this->when($b->entry_authorized_at)];
            })->all(), ['c', 'c', 'c', 't', 'c', 'm', 'm', 'm', 'm', 'm', 'm', 'c', 'c', 't', 't', 't']);

        // ---- Payments ----
        $x->sheet('Payments')->table(['Received', 'Booking', 'Customer', 'Amount', 'Method', 'Reference', 'Type', 'Received by'],
            DB::table('booking_payments')->orderBy('received_at')->orderBy('id')->get()->map(fn ($p) => [$this->when($p->received_at), $codes[$p->booking_id] ?? '', $names[$p->booking_id] ?? '', (int) $p->amount, $this->method($p->method), (string) $p->reference, $p->kind === 'advance' ? 'First payment' : 'Later payment', $users[$p->received_by] ?? ''])->all(),
            ['t', 'c', 't', 'm', 'c', 't', 'c', 't']);

        // ---- Refunds and voids ----
        $refunds = DB::table('refunds')->get()->keyBy('source_id');
        $voidRows = DB::table('booking_voids')->orderBy('created_at')->get()->map(function ($v) use ($codes, $names, $refunds, $users) {
            $r = $refunds->get($v->booking_id);

            return [$this->when($v->created_at), $codes[$v->booking_id] ?? '', $names[$v->booking_id] ?? '', $v->reason, $r ? (int) $r->amount : 0, $r ? $this->method($r->method) : 'No refund', $r ? (string) $r->reference : '', $users[$v->initiated_by] ?? ''];
        })->all();
        $x->sheet('Refunds and voids')->table(['Voided at', 'Booking', 'Customer', 'Reason', 'Refund paid', 'Refund method', 'Reference', 'Done by'], $voidRows, ['t', 'c', 't', 't', 'm', 'c', 't', 't']);

        // ---- Reserved slots ----
        $x->sheet('Reserved slots')->table(['Match date', 'Slot', 'Customer', 'Mobile', 'Note', 'Status', 'Reserved by', 'Reserved at', 'Closed by', 'Closed at', 'Booking'],
            DB::table('slot_reservations')->orderBy('slot_date')->orderBy('slot_no')->get()->map(fn ($r) => [substr((string) $r->slot_date, 0, 10), $slot((int) $r->slot_no), $r->customer_name, $r->customer_mobile, (string) $r->note,
                ['active' => 'Reserved', 'released' => 'Released', 'converted' => 'Became a booking', 'expired' => 'Expired'][$r->status] ?? $r->status, $users[$r->reserved_by] ?? '', $this->when($r->reserved_at), $users[$r->released_by] ?? '', $this->when($r->released_at), $codes[$r->booking_id] ?? ''])->all(),
            ['c', 'c', 't', 'c', 't', 'c', 't', 't', 't', 't', 'c']);

        // ---- Shop sales ----
        $items = DB::table('retail_sale_items')->get()->groupBy('retail_sale_id');
        $pays = DB::table('retail_payments')->get()->groupBy('retail_sale_id');
        $x->sheet('Shop sales')->table(['Sale', 'Sold at', 'Items', 'Total', 'Paid by', 'Status', 'Sold by'],
            DB::table('retail_sales')->orderBy('sold_at')->orderBy('id')->get()->map(fn ($s) => [$s->code, $this->when($s->sold_at),
                ($items[$s->id] ?? collect())->map(fn ($i) => $i->name_snapshot.' × '.$i->qty)->implode(', '),
                (int) $s->total, ($pays[$s->id] ?? collect())->map(fn ($p) => $this->method($p->method))->unique()->implode(', '), $s->status === 'voided' ? 'VOIDED' : 'Completed', $users[$s->sold_by] ?? ''])->all(),
            ['c', 't', 't', 'm', 'c', 'c', 't']);

        // ---- Expenses ----
        $cats = DB::table('expense_categories')->pluck('name', 'id');
        $x->sheet('Expenses')->table(['Spent at', 'Category', 'What for', 'Amount', 'Method', 'Reference', 'Entered by', 'Status'],
            DB::table('expenses')->orderBy('spent_at')->orderBy('id')->get()->map(fn ($e) => [$this->when($e->spent_at), $cats[$e->category_id] ?? '', $e->description, (int) $e->amount, $this->method($e->method), (string) $e->reference, $users[$e->entered_by] ?? '', $e->voided_at ? 'CANCELLED' : 'Counted'])->all(),
            ['t', 't', 't', 'm', 'c', 't', 't', 'c']);

        // ---- Cash ----
        $x->sheet('Cash counts')->table(['Day', 'Counted at', 'Expected cash', 'Counted cash', 'Difference', 'Result', 'Counted by', 'Note'],
            DB::table('cash_reconciliations')->orderBy('cash_date')->orderBy('performed_at')->get()->map(fn ($c) => [substr((string) $c->cash_date, 0, 10), $this->when($c->performed_at), (int) $c->expected_cash, (int) $c->counted_cash, (int) $c->difference,
                ['match' => 'Match', 'tolerance' => 'Tolerance', 'mismatch' => 'Mismatch'][$c->verdict] ?? $c->verdict, $users[$c->performed_by] ?? '', (string) $c->note])->all(),
            ['c', 't', 'm', 'm', 'm', 'c', 't', 't']);
        $x->sheet('Cash in-out')->table(['Day', 'Type', 'Amount', 'Reason', 'By', 'Written at'],
            DB::table('cash_movements')->orderBy('cash_date')->orderBy('id')->get()->map(fn ($m) => [substr((string) $m->cash_date, 0, 10), $m->type === 'removed' ? 'Taken out' : 'Added', (int) $m->amount, $m->reason, $users[$m->user_id] ?? '', $this->when($m->created_at)])->all(),
            ['c', 'c', 'm', 't', 't', 't']);

        return $x->build();
    }
}
