<?php

namespace Tests\Feature;

use App\Support\Assets;
use App\Support\StaffNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** The staff menu: what each role is shown on a computer and on a phone, and that it never leaks what they may not use. */
class StaffNavTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function labels(array $groups): array
    {
        return array_merge(...array_map(fn ($g) => array_column($g, 'label'), array_values($groups)));
    }

    public function test_the_owner_sees_every_menu_group_and_four_big_phone_buttons_with_verify_qr(): void
    {
        $groups = StaffNav::groups($this->owner());
        $this->assertSame(['Workspace', 'Money', 'Club', 'Admin', 'Help'], array_keys($groups));
        $this->assertContains('Health', $this->labels($groups));
        $this->assertContains('Settings', $this->labels($groups));
        $this->assertSame(['Home', 'Book', 'Verify', 'Shop'], array_column(StaffNav::tabs($this->owner()), 'label'));
        $this->assertContains('Daily cash', $this->labels($groups), 'Money is still one tap away, in More');
    }

    public function test_staff_do_not_see_owner_only_pages_in_the_menu(): void
    {
        $labels = $this->labels(StaffNav::groups($this->staff()));
        foreach (['Settings', 'Prices', 'Staff', 'Audit', 'Health', 'Products', 'Maintenance'] as $hidden) {
            $this->assertNotContains($hidden, $labels, "$hidden must not be shown to staff");
        }
        foreach (['Dashboard', 'Bookings', 'Verify QR', 'Shop (POS)', 'Daily cash'] as $shown) {
            $this->assertContains($shown, $labels);
        }
        $this->assertSame('Daily report', collect($labels)->first(fn ($l) => $l === 'Daily report'));
    }

    public function test_the_shop_operator_only_gets_home_and_shop_on_the_phone_bar(): void
    {
        $tabs = array_column(StaffNav::tabs($this->pos()), 'label');
        $this->assertSame(['Home', 'Shop'], $tabs);
        $labels = $this->labels(StaffNav::groups($this->pos()));
        $this->assertNotContains('Bookings', $labels);
        $this->assertNotContains('Daily cash', $labels);
    }

    public function test_the_phone_bar_never_has_more_than_four_buttons_plus_more(): void
    {
        foreach ([$this->owner(), $this->staff(), $this->pos()] as $u) {
            $this->assertLessThanOrEqual(4, count(StaffNav::tabs($u)));
        }
        $html = $this->actingAs($this->owner())->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('id="more-open"', $html);
        $this->assertStringContainsString('id="more-sheet"', $html);
        $this->assertSame(1, substr_count($html, 'class="tabmore"'));
    }

    public function test_log_out_and_the_public_site_are_in_the_phone_menu_and_the_computer_sidebar(): void
    {
        $html = $this->actingAs($this->staff())->get('/dashboard')->assertOk()->getContent();
        $this->assertGreaterThanOrEqual(2, substr_count($html, route('logout')), 'sidebar and phone menu each have a log out form');
        $this->assertStringContainsString('class="sheet-foot"', $html);
        $this->assertStringContainsString('Public site', $html);
    }

    public function test_the_online_menu_is_called_online_payments_everywhere(): void
    {
        $labels = $this->labels(StaffNav::groups($this->owner()));
        $this->assertContains('Online payments', $labels);
        $this->assertNotContains('Online', $labels, 'a bare "Online" is confusing');
        $this->actingAs($this->owner())->get('/online')->assertOk()->assertSee('<b>Online payments</b>', false)->assertSee('<h1>Online payments</h1>', false);
    }

    public function test_the_page_title_shows_in_the_top_bar_without_the_site_name(): void
    {
        $this->actingAs($this->owner())->get('/calendar')->assertOk()->assertSee('<b>Bookings</b>', false);
    }

    public function test_fonts_come_from_our_own_server_and_nothing_loads_from_google(): void
    {
        $css = file_get_contents(public_path('css/app.css'));
        $this->assertStringNotContainsString('googleapis', $css);
        $this->assertStringNotContainsString('http', $css, 'the staff style sheet must not pull anything from another site');
        preg_match_all("#url\('(/fonts/[^']+)'\)#", $css, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $f) {
            $this->assertFileExists(public_path($f), "$f is missing");
        }
        foreach (['OFL-DM-Sans-LICENSE.txt', 'OFL-Manrope-LICENSE.txt'] as $lic) {
            $this->assertFileExists(public_path('fonts/'.$lic));
        }
    }

    public function test_every_style_sheet_and_script_link_carries_a_fingerprint_so_updates_reach_every_browser(): void
    {
        foreach (['/login', '/'] as $guest) {
            $html = $this->get($guest)->getContent();
            preg_match_all('#(?:href|src)="[^"]*/(?:css|js)/[^"]+"#', $html, $m);
            $this->assertNotEmpty($m[0], "$guest links its files");
            foreach ($m[0] as $link) {
                $this->assertMatchesRegularExpression('#\.(?:css|js)\?v=[0-9a-f]{10}"#', $link, "$guest: $link has no fingerprint");
            }
        }
        foreach (['/dashboard', '/calendar', '/pos', '/prices', '/cash', '/scoreboard'] as $page) {
            $html = $this->actingAs($this->owner())->get($page)->getContent();
            preg_match_all('#(?:href|src)="[^"]*/(?:css|js)/[^"]+"#', $html, $m);
            foreach ($m[0] as $link) {
                $this->assertMatchesRegularExpression('#\.(?:css|js)\?v=[0-9a-f]{10}"#', $link, "$page: $link has no fingerprint");
            }
        }
        $a = Assets::url('css/app.css');
        $this->assertSame($a, Assets::url('css/app.css'));
        $this->assertStringEndsWith('?v='.substr(md5_file(public_path('css/app.css')), 0, 10), $a, 'the fingerprint is the file\'s own content');
    }

    public function test_dashboard_cards_are_plain_with_the_details_behind_a_small_i_button(): void
    {
        $html = $this->actingAs($this->owner())->get('/dashboard')->assertOk()->getContent();
        $this->assertSame(4, substr_count($html, '<details class="info">'), 'one i button on each of the four figures');
        $this->assertSame(1, preg_match('#<div class="stats">(.*?)</div>\s*<div class="overview">#s', $html, $cards));
        $this->assertStringNotContainsString('<small>', $cards[1], 'no grey description lines on the figure cards');
        $this->assertSame(1, preg_match('#<div class="quick">(.*?)</div>\s*@?#s', $html, $tiles));
        $this->assertStringNotContainsString('<small>', $tiles[1], 'the shortcut tiles are just a name');
        $this->assertStringContainsString('Matches that are played today', $html, 'the detail is still there, inside the i button');
        $this->assertStringContainsString('Money received today', $this->actingAs($this->owner())->get('/dashboard?tab=money')->getContent());
        $this->assertStringNotContainsString('keep your club moving', $html, 'no filler line in the hero');
        $this->assertStringNotContainsString('Count and close the day', $html, 'the shortcut tiles are just a name');
        $this->assertStringContainsString('aria-label="About Slots still free today"', $html, 'the button has a name for screen readers');
    }

    public function test_a_single_date_picker_shows_its_day_by_itself_and_has_no_show_button(): void
    {
        $this->actingAs($this->owner());
        foreach (['/calendar', '/cash', '/expenses', '/reports/daily', '/pos/sales'] as $page) {
            $html = $this->get($page)->assertOk()->getContent();
            $this->assertStringContainsString('class="datebar" data-autosubmit', $html, "$page picks the day by itself");
            $this->assertSame(0, preg_match('#<button class="btn small">Show</button>#', preg_replace('#<noscript>.*?</noscript>#s', '', $html)), "$page has no visible Show button");
            $this->assertStringContainsString('<noscript><button class="btn small">Show</button></noscript>', $html, "$page still works without scripts");
        }
        $range = $this->get('/reports')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-autosubmit', $range, 'two dates (from and to) still need the Show button');
        $this->assertStringContainsString('>Show</button>', $range);
    }

    public function test_no_inline_event_handlers_in_the_staff_layout(): void
    {
        $html = $this->actingAs($this->owner())->get('/dashboard')->getContent();
        $this->assertDoesNotMatchRegularExpression('/\son(click|change|submit|load)=/i', $html);
    }
}
