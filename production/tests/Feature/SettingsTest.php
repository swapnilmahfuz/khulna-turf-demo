<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_a_missing_setting_falls_back_to_the_default(): void
    {
        DB::table('system_settings')->where('key', 'cash_tolerance')->delete();
        $this->assertSame(100, app(Settings::class)->get('cash_tolerance'));
        $this->assertSame('x', app(Settings::class)->get('nope', 'x'));
    }

    public function test_changing_a_setting_is_audited_with_old_and_new_value(): void
    {
        app(Settings::class)->set('hold_minutes', 8, $this->owner());
        $this->assertSame(8, app(Settings::class)->get('hold_minutes'));
        $log = AuditLog::query()->where('action', 'setting.change')->latest('id')->first();
        $this->assertSame(['key' => 'hold_minutes', 'value' => 5], $log->before);
        $this->assertSame(['key' => 'hold_minutes', 'value' => 8], $log->after);
    }

    public function test_the_owner_saves_the_general_settings_and_bad_values_are_refused(): void
    {
        $this->actingAs($this->owner())->post('/settings/general', ['public_slots_days' => 60, 'staff_advance_days' => 45, 'hold_minutes' => 6, 'receipt_footer' => 'Thanks!', 'contact_phone' => '01711000000', 'online_min_advance' => 500, 'online_hold_minutes' => 5])->assertSessionHas('status');
        $s = app(Settings::class);
        $this->assertSame(45, $s->get('staff_advance_days'));
        $this->assertSame(6, $s->get('hold_minutes'));
        $this->assertSame('01711000000', $s->get('contact_phone'));
        foreach ([['staff_advance_days' => 0, 'hold_minutes' => 5], ['staff_advance_days' => 400, 'hold_minutes' => 5], ['staff_advance_days' => 60, 'hold_minutes' => 0], ['staff_advance_days' => 60, 'hold_minutes' => 31]] as $bad) {
            $this->actingAs($this->owner())->post('/settings/general', $bad)->assertSessionHasErrors();
        }
        $this->assertSame(45, $s->get('staff_advance_days'));
    }

    public function test_screens_render_for_the_owner_on_phone_and_desktop_markup(): void
    {
        $this->actingAs($this->owner());
        $this->get('/dashboard')->assertOk()->assertSee('Today (Asia/Dhaka)')->assertSee('class="tabs"', false)->assertSee('class="side"', false);
        $this->get('/settings')->assertOk()->assertSee('Void PIN')->assertSee('No PIN is set yet.');
        $this->get('/prices')->assertOk()->assertSee('Mon ৳', false);
    }
}
