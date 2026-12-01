<?php

namespace Tests\Feature;

use App\Support\Preflight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class PreflightTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Cache::flush();
        $this->nowIs('2026-12-05 10:00:00');
    }

    private function level(string $label): string
    {
        foreach (app(Preflight::class)->checks() as $c) {
            if (str_starts_with($c['label'], $label)) {
                return $c['level'];
            }
        }
        $this->fail("no check {$label}");
    }

    public function test_cron_is_fail_before_the_first_run_ok_after_it_and_warns_then_fails_when_it_stops(): void
    {
        $this->assertSame('fail', $this->level('Cron'));
        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertSame('ok', $this->level('Cron'));
        $this->nowIs('2026-12-05 10:08:00');
        $this->assertSame('warn', $this->level('Cron'));
        $this->nowIs('2026-12-05 10:30:00');
        $this->assertSame('fail', $this->level('Cron'));
    }

    public function test_unsafe_settings_are_reported(): void
    {
        config(['app.debug' => true, 'app.url' => 'http://x.test']);
        $this->assertSame('fail', $this->level('Debug mode'));
        $this->assertSame('warn', $this->level('Site address'));
        config(['app.debug' => false, 'app.url' => 'https://x.test']);
        $this->assertSame('ok', $this->level('Debug mode'));
        $this->assertSame('ok', $this->level('Site address'));
        $this->assertSame('ok', $this->level('Database'));
    }

    public function test_the_command_fails_loudly_and_the_health_page_is_for_the_owner_only(): void
    {
        $this->artisan('app:preflight')->expectsOutputToContain('[FAIL] Cron')->assertExitCode(1);
        $this->artisan('schedule:run');
        config(['app.debug' => false]);
        $this->actingAs($this->owner())->get('/admin/health')->assertOk()->assertSee('Health check')->assertSee('Cron (every minute)');
        $this->actingAs($this->staff())->get('/admin/health')->assertForbidden();
        $this->actingAs($this->pos())->get('/admin/health')->assertForbidden();
        $this->actingAs($this->owner())->get('/dashboard')->assertSee('Health');
    }
}
