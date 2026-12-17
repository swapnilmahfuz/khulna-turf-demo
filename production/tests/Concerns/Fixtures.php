<?php

namespace Tests\Concerns;

use App\Models\Booking;
use App\Models\Turf;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Booking\HoldService;
use App\Services\VoidPin;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait Fixtures
{
    protected function seedBase(): void
    {
        $this->seed(DatabaseSeeder::class);
    }

    protected function owner(): User
    {
        return User::query()->where('role', 'owner')->firstOrFail();
    }

    protected function staff(array $attrs = []): User
    {
        return User::factory()->staff()->create($attrs);
    }

    protected function partner(array $attrs = []): User
    {
        return User::factory()->partner()->create($attrs);
    }

    protected function pos(array $attrs = []): User
    {
        return User::factory()->pos()->create($attrs);
    }

    protected function turf(): Turf
    {
        return Turf::main();
    }

    protected function customerId(string $mobile = '01711111111'): int
    {
        return DB::table('customers')->insertGetId(['turf_id' => $this->turf()->id, 'name' => 'Rahim', 'mobile' => $mobile, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** A valid booking row; override any column. */
    protected function bookingRow(array $o = []): array
    {
        $n = random_int(100000, 999999);

        return array_merge([
            'turf_id' => $this->turf()->id, 'customer_id' => $o['customer_id'] ?? $this->customerId('017'.random_int(10000000, 99999999)),
            'code' => 'KT-'.$n, 'verify_token' => Str::random(32), 'request_key' => (string) Str::uuid(),
            'slot_date' => '2026-12-05', 'slot_no' => 3, 'starts_at' => '2026-12-05 03:00:00', 'ends_at' => '2026-12-05 04:30:00',
            'customer_name_snapshot' => 'Rahim', 'customer_mobile_snapshot' => '01711111111', 'day_type' => 'weekend',
            'base_price' => 2200, 'discount_type' => 'none', 'discount_value' => 0, 'discount_amount' => 0,
            'total' => 2200, 'paid_total' => 500, 'refunded_total' => 0, 'status' => 'confirmed',
            'created_by' => $this->owner()->id, 'created_at' => now(), 'updated_at' => now(),
        ], $o);
    }

    protected function insertBooking(array $o = []): int
    {
        return DB::table('bookings')->insertGetId($this->bookingRow($o));
    }

    /** Hold a slot and confirm a booking through the real services. */
    protected function bookSlot(?User $user = null, string $date = '2026-12-05', int $slot = 14, int $pay = 500, array $extra = []): Booking
    {
        $user ??= $this->staff();
        $hold = app(HoldService::class)->create($user, $date, $slot);

        return app(BookingService::class)->confirm($user, array_merge([
            'hold_id' => $hold['hold_id'], 'request_key' => (string) Str::uuid(), 'mobile' => '01711111111', 'name' => 'Rahim',
            'discount_type' => 'none', 'discount_value' => 0, 'payment_amount' => $pay, 'method' => 'cash',
        ], $extra));
    }

    protected function setPin(string $pin = '482913'): void
    {
        app(VoidPin::class)->set($this->owner(), $pin);
    }

    protected function uuid(): string
    {
        return (string) Str::uuid();
    }

    /** Time stands still at 2026-12-02 10:00 Dhaka (a Wednesday) unless a test moves it. */
    protected function nowIs(string $at = '2026-12-02 10:00:00'): void
    {
        Carbon::setTestNow(Carbon::parse($at, 'Asia/Dhaka'));
    }
}
