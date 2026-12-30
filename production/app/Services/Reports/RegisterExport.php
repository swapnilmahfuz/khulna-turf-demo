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

    /** A date for an Excel cell: a real date shown as 13.12.2026 (sortable); empty when there is none (R67). */
    private function day(mixed $v): mixed
    {
        return $v === null || $v === '' ? '' : Carbon::parse(substr((string) $v, 0, 10))->startOfDay();
    }

    /** A date-time for an Excel cell: a real date-time shown as 13.12.2026 7:30 pm. */
    private function at(mixed $v): mixed
    {
        return $v === null || $v === '' ? '' : Carbon::parse($v);
    }

    /** "12.00 - 01.30 AM" the way the Owner's own sheet writes a slot (the last slot of the morning ends 11.59 AM, of the night 11.59 PM). */
    public static function slotTime(array $l): string
    {
        $t = function (string $hhmm): string {
            [$h, $m] = array_map('intval', explode(':', $hhmm));
            $h %= 24;

            return sprintf('%02d.%02d', $h % 12 === 0 ? 12 : $h % 12, $m);
        };
        $end = match ($l['end24']) {
            '12:00' => '11.59 AM',
            '24:00' => '11.59 PM',
            default => $t($l['end24']).' '.((int) substr($l['end24'], 0, 2) % 24 >= 12 ? 'PM' : 'AM'),
        };

        return $t($l['start24']).' - '.$end;
    }

    /** The part of the day, in the Owner's words (the sheet's "Day/Night" column). */
    public static function dayPart(int $slot): string
    {
        return match (true) {
            $slot <= 3 => 'Night', $slot <= 5 => 'Early morning', $slot <= 8 => 'Morning', $slot <= 10 => 'Noon', $slot <= 12 => 'Afternoon', $slot === 13 => 'Evening', default => 'Night',
        };
    }

    /**
     * The booking register the way the Owner's Google Sheet looks: one tab per month (this month and the next two), one block per day with all 16 slots,
     * with the customer's name and number. The money here is the system's true figures; the other sheets of the file are unchanged (R67).
     */
    private function registerMonths(XlsxWriter $x): void
    {
        $first = Carbon::parse($this->clock->today())->startOfMonth();
        for ($m = 0; $m < 3; $m++) {
            $start = $first->copy()->addMonthsNoOverflow($m);
            $from = $start->format('Y-m-d');
            $to = $start->copy()->endOfMonth()->format('Y-m-d');
            $bookings = DB::table('bookings')->where('status', 'confirmed')->whereBetween('slot_date', [$from, $to])->get()->groupBy(fn ($b) => substr((string) $b->slot_date, 0, 10));
            $ids = $bookings->flatten(1)->pluck('id')->all();
            $payments = $ids === [] ? collect() : DB::table('booking_payments')->whereIn('booking_id', $ids)->orderBy('received_at')->orderBy('id')->get()->groupBy('booking_id');
            $holds = DB::table('slot_reservations')->where('status', 'active')->whereBetween('slot_date', [$from, $to])->get()->groupBy(fn ($r) => substr((string) $r->slot_date, 0, 10));
            $blocks = DB::table('maintenance_slots as ms')->join('maintenance_blocks as mb', 'mb.id', '=', 'ms.maintenance_block_id')->where('ms.state', 'blocked')->whereNull('mb.released_at')
                ->whereBetween('mb.slot_date', [$from, $to])->get(['mb.slot_date', 'ms.slot_no', 'mb.reason'])->groupBy(fn ($r) => substr((string) $r->slot_date, 0, 10));
            $costs = DB::table('expenses')->whereNull('voided_at')->whereBetween('spent_at', [$from.' 00:00:00', $to.' 23:59:59'])->selectRaw('DATE(spent_at) d, SUM(amount) a')->groupBy('d')->pluck('a', 'd');

            $x->sheet($start->format('M Y'))->widths([19, 14, 10, 26, 14, 11, 11, 11, 18, 40]);
            $x->row([['Booking register · '.$start->format('F Y'), XlsxWriter::TITLE]], 28);
            $x->row([['One block per day. Total, Advance (first payment) and Due are the true figures from the system. Status: Confirm, Hold (kept for a customer, no payment) or Blocked.', XlsxWriter::NOTE]]);
            $x->row([]);
            for ($d = $start->copy(); $d->format('Y-m-d') <= $to; $d->addDay()) {
                $key = $d->format('Y-m-d');
                $day = $bookings->get($key, collect())->keyBy('slot_no');
                $sale = (int) $day->sum('total');
                $paid = (int) $day->sum('paid_total');
                $due = (int) $day->sum(fn ($b) => max(0, (int) $b->total - ((int) $b->paid_total - (int) $b->refunded_total)));
                $band = XlsxWriter::DAYH;
                $x->row([[$d->format('d.m.Y').' '.$d->format('l'), $band], ['', $band], ['Bookings '.$day->count(), $band], ['Sale ৳'.number_format($sale), $band], ['', $band],
                    ['Collected ৳'.number_format($paid), $band], ['', $band], ['Due ৳'.number_format($due), $band], ['Cost ৳'.number_format((int) ($costs[$key] ?? 0)), $band], ['', $band]], 22);
                $x->row(array_map(fn ($h) => [$h, XlsxWriter::H], ['Slot Time', 'Day/Night', 'Status', 'Name', 'Number', 'Total', 'Advance', 'Due', 'Pay Type', 'Remarks']), 20);
                $res = $holds->get($key, collect())->keyBy('slot_no');
                $blk = $blocks->get($key, collect())->keyBy('slot_no');
                for ($n = 1; $n <= 16; $n++) {
                    $o = $n % 2 === 0;
                    $t = $o ? XlsxWriter::T2 : XlsxWriter::T;
                    $c = $o ? XlsxWriter::C2 : XlsxWriter::C;
                    $mo = $o ? XlsxWriter::M2 : XlsxWriter::M;
                    $head = [[self::slotTime($this->clock->slotLabels($n)), $c], [self::dayPart($n), $c]];
                    if ($b = $day->get($n)) {
                        $list = $payments->get($b->id, collect());
                        $methods = $list->pluck('method')->unique()->map(fn ($mm) => $this->method($mm))->implode(' + ');
                        $remarks = array_filter([$b->late_entry ? 'Paid later'.($b->late_reason ? ': '.$b->late_reason : '') : '', (string) $b->note, (int) $b->offer_amount > 0 ? 'Offer ৳'.number_format((int) $b->offer_amount).($b->offer_name ? ' ('.$b->offer_name.')' : '') : '', (int) $b->discount_amount > 0 ? 'Discount ৳'.number_format((int) $b->discount_amount) : '', $b->source === 'online' ? 'Online booking' : '']);
                        $row = [['Confirm', $c], [$b->customer_name_snapshot, $t], [$b->customer_mobile_snapshot, $c], [(int) $b->total, $mo], [(int) ($list->first()->amount ?? 0), $mo],
                            [max(0, (int) $b->total - ((int) $b->paid_total - (int) $b->refunded_total)), $mo], [$methods, $c], [implode(' · ', $remarks), $t]];
                    } elseif ($r = $res->get($n)) {
                        $row = [['Hold', $c], [$r->customer_name, $t], [$r->customer_mobile, $c], ['', $mo], ['', $mo], ['', $mo], ['', $c], [(string) $r->note, $t]];
                    } elseif ($k = $blk->get($n)) {
                        $row = [['Blocked', $c], ['', $t], ['', $c], ['', $mo], ['', $mo], ['', $mo], ['', $c], [(string) $k->reason, $t]];
                    } else {
                        $row = [['', $c], ['', $t], ['', $c], ['', $mo], ['', $mo], ['', $mo], ['', $c], ['', $t]];
                    }
                    $x->row(array_merge($head, $row));
                }
                $x->row([]);
            }
        }
    }

    /** @return string the .xlsx file contents */
    public function build(): string
    {
        $x = new XlsxWriter;
        $this->registerMonths($x);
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
        $line('Offers given (confirmed bookings)', (int) $active->sum('offer_amount'), 'Taka taken off by offers (R80). It is already out of the sales value above.', true);
        $line('Money collected on bookings', (int) DB::table('booking_payments')->sum('amount'), 'All payments received (before refunds).', true);
        $line('Refunds paid', (int) DB::table('refunds')->sum('amount'), '', true);
        $line('Still to collect on confirmed bookings', max(0, $sales - ($paid - (int) $active->sum('refunded_total'))), '', true);
        $line('Shop sales (completed)', (int) DB::table('retail_sales')->where('status', 'completed')->sum('total'), '', true);
        $line('Expenses (not cancelled)', (int) DB::table('expenses')->whereNull('voided_at')->sum('amount'), '', true);
        $line('Slots reserved right now', (int) DB::table('slot_reservations')->where('status', 'active')->count(), 'Kept for a customer without payment.');
        $x->row([]);
        $x->row([['Sheets in this file', XlsxWriter::LABEL], ['', XlsxWriter::LABEL], ['', XlsxWriter::LABEL]]);
        foreach (['The first three sheets (this month and the next two)' => 'The booking register the way your Google Sheet looks: every day, all 16 slots, with name and number.', 'Daily summary' => 'One line per day: what came in, what went out.', 'Bookings' => 'Every booking with its money.', 'Payments' => 'Every payment taken on a booking.', 'Refunds and voids' => 'Cancelled bookings and refunds paid.', 'Reserved slots' => 'Slots kept for customers.', 'Shop sales' => 'Shop (POS) sales.', 'Expenses' => 'Money spent.', 'Cash counts' => 'Each drawer count and its result.', 'Cash in-out' => 'Cash taken out or added.'] as $k => $v) {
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
            array_map(fn ($d, $v) => [$this->day($d), $v['made'], $v['played'], $v['booking_in'], $v['refund'], $v['shop'], $v['expense'], $v['booking_in'] - $v['refund'] + $v['shop'] - $v['expense']], array_keys($days), array_values($days)),
            ['d', 'c', 'c', 'm', 'm', 'm', 'm', 'm']);

        // ---- Bookings ----
        $x->sheet('Bookings')->table(['Code', 'Match date', 'Slot', 'Customer', 'Mobile', 'Price', 'Offer', 'Discount', 'Total', 'Paid', 'Refunded', 'Due', 'Status', 'Booked', 'Made on', 'Made by', 'Entered'],
            $bookings->map(function ($b) use ($slot, $users) {
                $void = $b->status === 'voided';

                return [$b->code, $this->day($b->slot_date), $slot((int) $b->slot_no), $b->customer_name_snapshot, $b->customer_mobile_snapshot, (int) $b->base_price, (int) $b->offer_amount, (int) $b->discount_amount, (int) $b->total, (int) $b->paid_total, (int) $b->refunded_total,
                    $void ? 0 : max(0, (int) $b->total - ((int) $b->paid_total - (int) $b->refunded_total)), $void ? 'VOIDED' : 'Confirmed', $b->source === 'online' ? 'Online' : 'At the turf', $this->at($b->created_at), $users[$b->created_by] ?? '', $this->at($b->entry_authorized_at)];
            })->all(), ['c', 'd', 'c', 't', 'c', 'm', 'm', 'm', 'm', 'm', 'm', 'm', 'c', 'c', 'g', 't', 'g']);

        // ---- Payments ----
        $x->sheet('Payments')->table(['Received', 'Booking', 'Customer', 'Amount', 'Method', 'Reference', 'Type', 'Received by'],
            DB::table('booking_payments')->orderBy('received_at')->orderBy('id')->get()->map(fn ($p) => [$this->at($p->received_at), $codes[$p->booking_id] ?? '', $names[$p->booking_id] ?? '', (int) $p->amount, $this->method($p->method), (string) $p->reference, $p->kind === 'advance' ? 'First payment' : 'Later payment', $users[$p->received_by] ?? ''])->all(),
            ['g', 'c', 't', 'm', 'c', 't', 'c', 't']);

        // ---- Refunds and voids ----
        $refunds = DB::table('refunds')->get()->keyBy('source_id');
        $voidRows = DB::table('booking_voids')->orderBy('created_at')->get()->map(function ($v) use ($codes, $names, $refunds, $users) {
            $r = $refunds->get($v->booking_id);

            return [$this->at($v->created_at), $codes[$v->booking_id] ?? '', $names[$v->booking_id] ?? '', $v->reason, $r ? (int) $r->amount : 0, $r ? $this->method($r->method) : 'No refund', $r ? (string) $r->reference : '', $users[$v->initiated_by] ?? ''];
        })->all();
        $x->sheet('Refunds and voids')->table(['Voided at', 'Booking', 'Customer', 'Reason', 'Refund paid', 'Refund method', 'Reference', 'Done by'], $voidRows, ['g', 'c', 't', 't', 'm', 'c', 't', 't']);

        // ---- Reserved slots ----
        $x->sheet('Reserved slots')->table(['Match date', 'Slot', 'Customer', 'Mobile', 'Note', 'Status', 'Reserved by', 'Reserved at', 'Closed by', 'Closed at', 'Booking'],
            DB::table('slot_reservations')->orderBy('slot_date')->orderBy('slot_no')->get()->map(fn ($r) => [$this->day($r->slot_date), $slot((int) $r->slot_no), $r->customer_name, $r->customer_mobile, (string) $r->note,
                ['active' => 'Reserved', 'released' => 'Released', 'converted' => 'Became a booking', 'expired' => 'Expired'][$r->status] ?? $r->status, $users[$r->reserved_by] ?? '', $this->at($r->reserved_at), $users[$r->released_by] ?? '', $this->at($r->released_at), $codes[$r->booking_id] ?? ''])->all(),
            ['d', 'c', 't', 'c', 't', 'c', 't', 'g', 't', 'g', 'c']);

        // ---- Shop sales ----
        $items = DB::table('retail_sale_items')->get()->groupBy('retail_sale_id');
        $pays = DB::table('retail_payments')->get()->groupBy('retail_sale_id');
        $x->sheet('Shop sales')->table(['Sale', 'Sold at', 'Items', 'Total', 'Paid by', 'Status', 'Sold by'],
            DB::table('retail_sales')->orderBy('sold_at')->orderBy('id')->get()->map(fn ($s) => [$s->code, $this->at($s->sold_at),
                ($items[$s->id] ?? collect())->map(fn ($i) => $i->name_snapshot.' × '.$i->qty)->implode(', '),
                (int) $s->total, ($pays[$s->id] ?? collect())->map(fn ($p) => $this->method($p->method))->unique()->implode(', '), $s->status === 'voided' ? 'VOIDED' : 'Completed', $users[$s->sold_by] ?? ''])->all(),
            ['c', 'g', 't', 'm', 'c', 'c', 't']);

        // ---- Expenses ----
        $cats = DB::table('expense_categories')->pluck('name', 'id');
        $x->sheet('Expenses')->table(['Spent at', 'Category', 'What for', 'Amount', 'Method', 'Reference', 'Entered by', 'Status'],
            DB::table('expenses')->orderBy('spent_at')->orderBy('id')->get()->map(fn ($e) => [$this->at($e->spent_at), $cats[$e->category_id] ?? '', $e->description, (int) $e->amount, $this->method($e->method), (string) $e->reference, $users[$e->entered_by] ?? '', $e->voided_at ? 'CANCELLED' : 'Counted'])->all(),
            ['g', 't', 't', 'm', 'c', 't', 't', 'c']);

        // ---- Cash ----
        $x->sheet('Cash counts')->table(['Day', 'Counted at', 'Expected cash', 'Counted cash', 'Difference', 'Result', 'Counted by', 'Note'],
            DB::table('cash_reconciliations')->orderBy('cash_date')->orderBy('performed_at')->get()->map(fn ($c) => [$this->day($c->cash_date), $this->at($c->performed_at), (int) $c->expected_cash, (int) $c->counted_cash, (int) $c->difference,
                ['match' => 'Match', 'tolerance' => 'Tolerance', 'mismatch' => 'Mismatch'][$c->verdict] ?? $c->verdict, $users[$c->performed_by] ?? '', (string) $c->note])->all(),
            ['d', 'g', 'm', 'm', 'm', 'c', 't', 't']);
        $x->sheet('Cash in-out')->table(['Day', 'Type', 'Amount', 'Reason', 'By', 'Written at'],
            DB::table('cash_movements')->orderBy('cash_date')->orderBy('id')->get()->map(fn ($m) => [$this->day($m->cash_date), $m->type === 'removed' ? 'Taken out' : 'Added', (int) $m->amount, $m->reason, $users[$m->user_id] ?? '', $this->at($m->created_at)])->all(),
            ['d', 'c', 'm', 't', 't', 'g']);

        return $x->build();
    }
}
