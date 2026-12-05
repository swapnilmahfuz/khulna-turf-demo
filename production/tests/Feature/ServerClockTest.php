<?php

namespace Tests\Feature;

use App\Support\BusinessClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** The turf runs on the SERVER's clock (Dhaka time). A phone or PC with a wrong date changes nothing in the system. */
class ServerClockTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_today_and_the_slot_on_the_dashboard_come_from_the_server_clock(): void
    {
        $this->nowIs('2026-12-04 14:10:00');   // Dhaka
        $html = $this->actingAs($this->owner())->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('2026-12-04', $html);
        $this->assertStringContainsString('slot 10 (1:30 pm – 3:00 pm)', $html, 'the slot now and its time in am/pm');
        $this->assertStringNotContainsString('2027-01', $html);
    }

    public function test_a_wrong_device_cannot_change_which_day_the_server_shows(): void
    {
        $this->nowIs('2026-12-04 14:10:00');
        $owner = $this->owner();
        // whatever the browser sends (even a date in the query of another month), "today" for the calendar and the public site is the server's
        $this->actingAs($owner)->get('/calendar')->assertOk()->assertSee('value="2026-12-04"', false);
        $this->actingAs($owner)->get('/calendar?date=2020-01-01')->assertSee('value="2026-12-04"', false);   // a day in the past is not possible: it shows today
        auth()->logout();
        $this->get('/')->assertOk()->assertSee('Friday, 4 December 2026');
        $this->get('/?date=2027-01-04')->assertOk()->assertSee('Monday, 4 January 2027');   // a date only shows when it is asked for, within the days ahead
        $this->assertSame('2026-12-04', app(BusinessClock::class)->today());
    }

    public function test_every_staff_page_tells_the_browser_the_server_time_so_a_wrong_device_can_be_noticed(): void
    {
        $before = (int) round(microtime(true) * 1000);
        $html = $this->actingAs($this->staff())->get('/dashboard')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<meta name="server-now" content="(\d{13})">/', $html, $m));
        $this->assertEqualsWithDelta($before, (int) $m[1], 5000, 'the number is the server clock in milliseconds');
        $this->assertStringContainsString('id="clockwarn"', $html);
        $this->assertStringContainsString('hidden', substr($html, strpos($html, 'id="clockwarn"'), 80), 'hidden until the browser finds a difference');
        $this->get('/login')->assertDontSee('server-now', false);
    }

    public function test_health_shows_the_server_time(): void
    {
        $this->nowIs('2026-12-04 14:10:00');
        $this->actingAs($this->owner())->get('/admin/health')->assertOk()->assertSee('Server clock')->assertSee('never the clock of a phone or PC');
    }
}
