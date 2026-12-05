<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BusinessClock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    public function test_it_creates_one_turf_16_slots_32_prices_settings_and_the_owner(): void
    {
        $this->seedBase();
        $this->assertSame(1, DB::table('turfs')->count());
        $slots = DB::table('slot_definitions')->orderBy('slot_no')->get();
        $this->assertCount(16, $slots);
        $this->assertSame('00:00:00', $slots[0]->start_time);
        $this->assertSame('01:30:00', $slots[0]->end_time);
        $this->assertSame('22:30:00', $slots[15]->start_time);
        $this->assertSame('24:00:00', $slots[15]->end_time);
        $this->assertSame(32, DB::table('slot_prices')->count());
        $this->assertSame(1, DB::table('streaming_settings')->count());
        $this->assertSame(60, (int) DB::table('system_settings')->where('key', 'staff_advance_days')->value('value'));
        $this->assertSame(5, (int) DB::table('system_settings')->where('key', 'hold_minutes')->value('value'));
        $owner = $this->owner();
        $this->assertSame('01700000000', $owner->login);
        $this->assertTrue(Hash::check('owner-test-password', $owner->password));
        $this->assertNull($owner->pin_hash, 'the Owner sets the PIN themselves');
    }

    public function test_the_slot_table_matches_the_business_clock(): void
    {
        $this->seedBase();
        $clock = app(BusinessClock::class);
        foreach (DB::table('slot_definitions')->get() as $s) {
            $l = $clock->slotLabels($s->slot_no);
            $this->assertSame($l['start24'].':00', $s->start_time);
            $this->assertSame($l['end24'].':00', $s->end_time);
        }
    }

    public function test_running_it_again_changes_nothing_and_keeps_the_owners_password(): void
    {
        $this->seedBase();
        $this->owner()->update(['password' => 'changed-by-owner-1']);
        DB::table('system_settings')->where('key', 'hold_minutes')->update(['value' => '7']);
        $this->seedBase();
        $this->assertSame(1, User::query()->where('role', 'owner')->count());
        $this->assertSame(32, DB::table('slot_prices')->count());
        $this->assertSame(16, DB::table('slot_definitions')->count());
        $this->assertSame(34, DB::table('permissions')->count());
        $this->assertTrue(Hash::check('changed-by-owner-1', $this->owner()->password));
        $this->assertSame(7, (int) DB::table('system_settings')->where('key', 'hold_minutes')->value('value'));
    }

    public function test_it_refuses_to_run_without_an_owner_password(): void
    {
        config(['turf.owner.password' => '']);
        $this->expectException(RuntimeException::class);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_it_refuses_a_short_owner_password(): void
    {
        config(['turf.owner.password' => 'short']);
        $this->expectException(RuntimeException::class);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_role_defaults_are_loaded(): void
    {
        $this->seedBase();
        $this->assertSame(34, DB::table('role_permissions')->where('role', 'owner')->count());
        $this->assertSame(2, DB::table('role_permissions')->where('role', 'pos_operator')->count());
    }
}
