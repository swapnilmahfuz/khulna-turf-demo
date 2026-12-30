<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;

/** CSV export of the raw rows (PRD §3.12 / docs/07). Formula-injection safe: a cell that starts with = + - @ tab or CR gets a leading apostrophe. */
class ExportService
{
    public const TYPES = ['bookings', 'payments', 'sales', 'expenses'];

    public static function safe(mixed $v): string
    {
        $s = (string) $v;

        return $s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$s : $s;
    }

    /** @return array{0:array<int,string>,1:iterable<int,array<int,mixed>>} header + rows */
    public function rows(string $type, string $from, string $to): array
    {
        $range = ["{$from} 00:00:00", "{$to} 23:59:59"];

        return match ($type) {
            'bookings' => [['Code', 'Match date', 'Slot', 'Customer', 'Mobile', 'Base price', 'Offer', 'Discount', 'Total', 'Paid', 'Refunded', 'Due', 'Status', 'Created'],
                DB::table('bookings')->whereBetween('slot_date', [$from, $to])->orderBy('slot_date')->orderBy('slot_no')->get()->map(fn ($b) => [$b->code, $b->slot_date, $b->slot_no, $b->customer_name_snapshot, $b->customer_mobile_snapshot, $b->base_price, $b->offer_amount, $b->discount_amount, $b->total, $b->paid_total, $b->refunded_total, $b->status === 'voided' ? 0 : $b->total - ($b->paid_total - $b->refunded_total), $b->status, $b->created_at])],
            'payments' => [['Booking', 'Received at', 'Amount', 'Method', 'Reference', 'Kind', 'Received by'],
                DB::table('booking_payments')->join('bookings', 'bookings.id', '=', 'booking_payments.booking_id')->join('users', 'users.id', '=', 'booking_payments.received_by')->whereBetween('received_at', $range)->orderBy('received_at')->get(['bookings.code', 'received_at', 'amount', 'method', 'reference', 'kind', 'users.role'])->map(fn ($p) => [$p->code, $p->received_at, $p->amount, $p->method, $p->reference, $p->kind, $p->role])],
            'sales' => [['Sale', 'Sold at', 'Items', 'Subtotal', 'Total', 'Method', 'Status', 'Sold by'],
                DB::table('retail_sales')->join('users', 'users.id', '=', 'retail_sales.sold_by')->join('retail_payments', 'retail_payments.retail_sale_id', '=', 'retail_sales.id')->whereBetween('sold_at', $range)->orderBy('sold_at')
                    ->get(['retail_sales.id', 'retail_sales.code', 'sold_at', 'subtotal', 'total', 'retail_payments.method', 'status', 'users.role'])
                    ->map(fn ($s) => [$s->code, $s->sold_at, DB::table('retail_sale_items')->where('retail_sale_id', $s->id)->get()->map(fn ($i) => "{$i->name_snapshot} x{$i->qty}")->implode('; '), $s->subtotal, $s->total, $s->method, $s->status, $s->role])],
            'expenses' => [['Spent at', 'Category', 'Description', 'Amount', 'Method', 'Reference', 'Voided'],
                DB::table('expenses')->join('expense_categories', 'expense_categories.id', '=', 'expenses.category_id')->whereBetween('spent_at', $range)->orderBy('spent_at')->get(['spent_at', 'expense_categories.name as category', 'description', 'amount', 'method', 'reference', 'voided_at'])->map(fn ($e) => [$e->spent_at, $e->category, $e->description, $e->amount, $e->method, $e->reference, $e->voided_at ? 'yes' : ''])],
        };
    }

    public function csv(string $type, string $from, string $to): string
    {
        [$head, $rows] = $this->rows($type, $from, $to);
        $h = fopen('php://temp', 'w+');
        fwrite($h, "\xEF\xBB\xBF");   // so Excel reads the file as UTF-8
        fputcsv($h, $head);
        foreach ($rows as $r) {
            fputcsv($h, array_map(fn ($v) => self::safe($v), $r));
        }
        rewind($h);

        return stream_get_contents($h);
    }
}
