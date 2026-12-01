<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** The database itself refuses bad money, double booking and duplicate keys (CLAUDE.md hard rules). */
class SchemaTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function refuses(callable $fn, string $why): void
    {
        try {
            $fn();
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail("The database accepted: {$why}");
    }

    public function test_every_table_from_the_spec_exists(): void
    {
        $tables = ['users', 'permissions', 'role_permissions', 'user_permissions', 'customers', 'turfs', 'slot_definitions', 'slot_prices',
            'slot_occupancies', 'slot_holds', 'bookings', 'booking_status_history', 'booking_payments', 'booking_voids', 'refunds',
            'maintenance_blocks', 'maintenance_slots', 'sms_outbox', 'product_categories', 'products', 'stock_movements', 'retail_sales',
            'retail_sale_items', 'retail_payments', 'expense_categories', 'expenses', 'cash_openings', 'cash_movements', 'cash_reconciliations',
            'daily_reports', 'streaming_settings', 'news_posts', 'scoreboard_sessions', 'audit_logs', 'system_settings',
            'stream_devices', 'stream_device_commands', 'youtube_connections', 'stream_broadcasts', 'watch_credentials', 'watch_logins',
            'sessions', 'cache', 'jobs', 'failed_jobs', 'password_reset_tokens'];
        foreach ($tables as $t) {
            $this->assertTrue(Schema::hasTable($t), "missing table {$t}");
        }
    }

    public function test_money_columns_are_whole_unsigned_integers(): void
    {
        $money = ['bookings' => ['base_price', 'discount_amount', 'total', 'paid_total', 'refunded_total'], 'booking_payments' => ['amount'], 'refunds' => ['amount'],
            'slot_prices' => ['price'], 'products' => ['price', 'stock_qty'], 'retail_sales' => ['subtotal', 'total'], 'retail_payments' => ['amount'],
            'expenses' => ['amount'], 'cash_movements' => ['amount'], 'cash_openings' => ['amount']];
        foreach ($money as $table => $cols) {
            foreach ($cols as $col) {
                $type = DB::selectOne('SELECT COLUMN_TYPE t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $col])->t;
                $this->assertMatchesRegularExpression('/^int.*unsigned$/', $type, "{$table}.{$col} is {$type}");
            }
        }
    }

    public function test_a_booking_total_must_be_above_zero(): void
    {
        $this->refuses(fn () => $this->insertBooking(['total' => 0, 'paid_total' => 0]), 'total = 0');
    }

    public function test_paid_minus_refunded_must_stay_between_zero_and_total(): void
    {
        $this->refuses(fn () => $this->insertBooking(['paid_total' => 2300]), 'paid above total (overpay)');
        $this->refuses(fn () => $this->insertBooking(['paid_total' => 100, 'refunded_total' => 200]), 'refunded above paid');
        $this->assertIsInt($this->insertBooking(['paid_total' => 2200, 'refunded_total' => 2200, 'status' => 'voided']), 'full refund of a voided booking is fine');
    }

    public function test_the_same_slot_cannot_be_occupied_twice(): void
    {
        $turf = $this->turf()->id;
        $row = ['turf_id' => $turf, 'slot_date' => '2026-12-05', 'slot_no' => 7, 'kind' => 'block', 'created_at' => now(), 'updated_at' => now()];
        DB::table('slot_occupancies')->insert($row);
        $this->refuses(fn () => DB::table('slot_occupancies')->insert($row), 'a second occupancy for the same turf/date/slot');
        DB::table('slot_occupancies')->insert([...$row, 'slot_no' => 8]);
        DB::table('slot_occupancies')->insert([...$row, 'slot_date' => '2026-12-06']);
        $this->assertSame(3, DB::table('slot_occupancies')->count());
    }

    public function test_slot_numbers_outside_1_to_16_are_refused(): void
    {
        $this->refuses(fn () => DB::table('slot_occupancies')->insert(['turf_id' => $this->turf()->id, 'slot_date' => '2026-12-05', 'slot_no' => 0, 'kind' => 'block', 'created_at' => now(), 'updated_at' => now()]), 'slot 0');
        $this->refuses(fn () => DB::table('slot_occupancies')->insert(['turf_id' => $this->turf()->id, 'slot_date' => '2026-12-05', 'slot_no' => 17, 'kind' => 'block', 'created_at' => now(), 'updated_at' => now()]), 'slot 17');
    }

    public function test_a_request_key_can_be_used_once(): void
    {
        $key = (string) Str::uuid();
        $this->insertBooking(['request_key' => $key]);
        $this->refuses(fn () => $this->insertBooking(['request_key' => $key]), 'a second booking with the same request_key');
        $id = $this->insertBooking();
        $pay = ['booking_id' => $id, 'amount' => 100, 'method' => 'cash', 'kind' => 'additional', 'received_by' => $this->owner()->id, 'received_at' => now(), 'request_key' => $key, 'created_at' => now(), 'updated_at' => now()];
        DB::table('booking_payments')->insert($pay);
        $this->refuses(fn () => DB::table('booking_payments')->insert($pay), 'a second payment with the same request_key');
    }

    public function test_a_payment_must_be_above_zero(): void
    {
        $id = $this->insertBooking();
        $this->refuses(fn () => DB::table('booking_payments')->insert(['booking_id' => $id, 'amount' => 0, 'method' => 'cash', 'kind' => 'additional', 'received_by' => $this->owner()->id, 'received_at' => now(), 'request_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]), 'a payment of 0');
    }

    public function test_a_booking_gets_at_most_one_refund_and_one_void(): void
    {
        $id = $this->insertBooking(['status' => 'voided', 'paid_total' => 500]);
        $refund = fn (int $amount) => DB::table('refunds')->insert(['source_type' => 'booking', 'source_id' => $id, 'amount' => $amount, 'method' => 'cash', 'reason' => 'x', 'processed_by' => $this->owner()->id, 'refunded_at' => now(), 'request_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        $this->refuses(fn () => $refund(0), 'a refund of 0');
        $refund(200);
        $this->refuses(fn () => $refund(100), 'a second refund for the same booking (no instalments, R18)');
        $void = ['booking_id' => $id, 'reason' => 'x', 'initiated_by' => $this->owner()->id, 'pin_verified_at' => now()];
        DB::table('booking_voids')->insert($void);
        $this->refuses(fn () => DB::table('booking_voids')->insert($void), 'a second void');
    }

    public function test_one_hold_per_user(): void
    {
        $row = ['turf_id' => $this->turf()->id, 'slot_date' => '2026-12-05', 'slot_no' => 4, 'user_id' => $this->owner()->id, 'expires_at' => now()->addMinutes(5), 'token' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()];
        DB::table('slot_holds')->insert($row);
        $this->refuses(fn () => DB::table('slot_holds')->insert([...$row, 'slot_no' => 5, 'token' => (string) Str::uuid()]), 'two holds for one user');
    }

    public function test_sms_event_key_is_unique_so_a_booking_gets_at_most_two_messages(): void
    {
        $id = $this->insertBooking();
        $sms = fn (string $k) => DB::table('sms_outbox')->insert(['event_key' => $k, 'booking_id' => $id, 'to_mobile' => '01711111111', 'body' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        $sms("booking.confirmed:{$id}");
        $this->refuses(fn () => $sms("booking.confirmed:{$id}"), 'the same SMS event twice');
        $sms("booking.fully_paid:{$id}");
        $this->assertSame(2, DB::table('sms_outbox')->count());
    }

    public function test_stock_can_never_go_negative(): void
    {
        $pid = DB::table('products')->insertGetId(['turf_id' => $this->turf()->id, 'sku' => 'BALL', 'name' => 'Ball', 'price' => 500, 'stock_qty' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->refuses(fn () => DB::table('products')->where('id', $pid)->update(['stock_qty' => DB::raw('stock_qty - 2')]), 'stock below zero');
        $this->assertSame(1, (int) DB::table('products')->where('id', $pid)->value('stock_qty'));
    }

    public function test_nothing_important_can_be_hard_deleted_while_it_is_referenced(): void
    {
        $id = $this->insertBooking();
        DB::table('booking_payments')->insert(['booking_id' => $id, 'amount' => 500, 'method' => 'cash', 'kind' => 'advance', 'received_by' => $this->owner()->id, 'received_at' => now(), 'request_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        $this->refuses(fn () => DB::table('bookings')->where('id', $id)->delete(), 'deleting a booking that has payments');
        $this->refuses(fn () => DB::table('users')->where('id', $this->owner()->id)->delete(), 'deleting a user that has history');
    }

    public function test_audit_log_rows_cannot_be_changed_or_deleted_even_with_raw_sql(): void
    {
        $triggers = DB::select("SELECT TRIGGER_NAME n FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = 'audit_logs'");
        $this->assertCount(2, $triggers, 'the append-only triggers exist');
        $id = DB::table('audit_logs')->insertGetId(['action' => 'test.thing']);
        $this->refuses(fn () => DB::table('audit_logs')->where('id', $id)->update(['action' => 'hacked']), 'updating the audit log');
        $this->refuses(fn () => DB::table('audit_logs')->where('id', $id)->delete(), 'deleting from the audit log');
    }

    public function test_session_time_zone_is_dhaka(): void
    {
        $this->assertSame('+06:00', DB::selectOne('SELECT @@session.time_zone t')->t);
    }
}
