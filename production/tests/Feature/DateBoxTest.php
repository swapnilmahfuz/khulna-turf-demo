<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** R70: every date box reads DD/MM/YYYY on every computer. The browser part is dates.js (checked in a real browser by e2e/production-booking.mjs); here: the files are loaded and the server still gets plain 2026-12-13. */
class DateBoxTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs('2026-12-02 10:00:00');
    }

    public function test_the_staff_pages_and_the_public_site_load_the_date_box_script_and_keep_a_plain_date_box_as_the_fallback(): void
    {
        $owner = $this->owner();
        foreach (['/calendar?date=2026-12-12', '/bookings', '/reports', '/reports/daily', '/cash', '/expenses', '/pos/sales', '/audit', '/maintenance'] as $u) {
            $html = $this->actingAs($owner)->get($u)->assertOk()->getContent();
            $this->assertStringContainsString('js/dates.js', $html, "$u loads dates.js");
            $this->assertStringContainsString('css/datepop.css', $html, "$u loads the popup calendar style");
            $this->assertStringContainsString('type="date"', $html, "$u keeps the plain date box for a browser without scripts");
        }
        auth()->logout();
        $pub = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('js/dates.js', $pub);
        $this->assertStringContainsString('css/datepop.css', $pub);
        $this->assertStringContainsString('id="pub-date"', $pub);
    }

    public function test_the_server_still_takes_the_date_as_year_month_day_and_refuses_anything_else(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff)->get('/calendar?date=2026-12-12')->assertOk()->assertSee('12th December 2026, Saturday');
        // a typed-in "12/12/2026" never reaches the server (the box sends 2026-12-12); if it ever did, it is not a date
        $this->actingAs($staff)->get('/calendar?date=12/12/2026')->assertOk()->assertDontSee('12th December 2026, Saturday');
        $this->actingAs($staff)->getJson('/api/slots?date=2026-12-12')->assertOk()->assertJsonPath('date', '2026-12-12');
    }

    /** R72: the popup calendar starts weeks on Saturday, has Today / Tomorrow / Close and keeps both themes (the real clicks are in e2e/datepop.mjs). */
    public function test_the_popup_calendar_files_hold_the_agreed_design(): void
    {
        $js = (string) file_get_contents(public_path('js/dates.js'));
        $css = (string) file_get_contents(public_path('css/datepop.css'));
        $this->assertStringContainsString('WEEK_START = 6', $js, 'weeks start on Saturday');
        foreach (['Today', 'Tomorrow', 'Close', "'Asia/Dhaka'"] as $w) {
            $this->assertStringContainsString($w, $js);
        }
        $this->assertStringContainsString('.dpp-pub', $css, 'the public site has its own dark look');
        $this->assertStringContainsString('max-width:640px', $css, 'a phone gets a bottom sheet');
        $this->assertStringNotContainsString('showPicker', $js, 'the old browser calendar is no longer opened');
    }
}
