<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Services\Booking\BookingService;
use App\Services\Booking\HoldService;
use App\Services\Ops\MaintenanceService;
use App\Services\Public\LiveService;
use App\Services\Public\NewsService;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** R24 / R25: the login-free public site never shows any customer data. */
class PublicSiteTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs('2026-12-02 15:00:00');
        RateLimiter::clear('public');
    }

    private function news(array $o = []): int
    {
        return app(NewsService::class)->create($this->owner(), array_merge(['title' => 'New floodlights', 'body' => 'Brighter light for night games.'], $o));
    }

    public function test_the_day_chips_say_the_month_and_year_and_the_date_box_has_its_own_row(): void
    {
        $this->nowIs('2026-12-05 10:00:00');
        $h = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<b class="disp">5<sup>th</sup></b><small class="my">Dec 2026</small>', $h, 'today: 5th Dec 2026');
        $this->assertStringContainsString('<b class="disp">6<sup>th</sup></b><small class="my">Dec 2026</small>', $h);
        $this->assertStringContainsString('aria-label="Sunday, 6 December 2026"', $h);
        $this->assertStringContainsString('Weekend', $h);
        $chips = strpos($h, 'class="pub-days"');
        $box = strpos($h, 'class="pub-pickrow"');
        $this->assertGreaterThan(0, $chips);
        $this->assertGreaterThan($chips, $box, 'the date box comes after the chips, as its own row');
        $this->assertSame(1, preg_match('#<div class="pub-days">(.*?)\n  </div>#s', $h, $m));
        $this->assertStringNotContainsString('type="date"', $m[1], 'no date box hidden at the end of the sliding chips');
        $this->assertStringContainsString('Pick another date', $h);
        $this->assertStringContainsString('autocomplete="off"', substr($h, $box, 400), 'the browser does not bring back an old day');
        $this->assertStringNotContainsString('class="pub-chip more"', $h);
    }

    public function test_every_slot_card_carries_its_date_so_the_visitor_is_sure_which_day_it_is(): void
    {
        $this->nowIs('2026-12-05 10:00:00');
        $h = $this->get('/?date=2026-12-09')->assertOk()->getContent();
        $this->assertSame(16, substr_count($h, 'data-pub-slot='), 'all 16 slot cards');
        $this->assertSame(16, substr_count($h, '<div class="d">Wed, 9 Dec 2026</div>'));
    }

    public function test_a_picked_day_is_only_for_that_view_so_a_refresh_starts_from_today(): void
    {
        $js = file_get_contents(public_path('js/public.js'));
        $this->assertStringContainsString("searchParams.delete('date')", $js);
        $this->assertStringContainsString('history.replaceState', $js);
        $this->nowIs('2026-12-05 10:00:00');
        $first = $this->get('/')->getContent();   // opening the site fresh: today is the chosen chip
        $this->assertSame(1, preg_match('#<a class="pub-chip on[^"]*" href="[^"]*\?date=2026-12-05"\s+aria-current="date"#', $first));
    }

    public function test_the_three_tabs_open_without_logging_in(): void
    {
        $this->get('/')->assertOk()->assertSee('Slots')->assertSee('Feed')->assertSee('Live')->assertSee('Book the')->assertSee('Staff login');
        $this->get('/slots')->assertOk();
        $this->get('/feed')->assertOk()->assertSee('Nothing here yet');
        $this->get('/live')->assertOk()->assertSee('Not live right now');
        $this->actingAs($this->staff())->get('/')->assertSee('Staff workspace');
    }

    public function test_the_slots_page_shows_time_status_and_list_price_only(): void
    {
        $s = $this->staff();
        $this->nowIs('2026-12-02 10:00:00');
        $b = $this->bookSlot($s, '2026-12-05', 14, 500, ['name' => 'Secret Customer', 'mobile' => '01712345678']);
        app(HoldService::class)->create($s, '2026-12-05', 15);
        $this->nowIs('2026-12-02 15:00:00');
        $html = $this->get('/?date=2026-12-05')->assertOk()->getContent();
        foreach (['Secret Customer', '01712345678', $b->code, 'Rahim'] as $private) {
            $this->assertStringNotContainsString($private, $html);
        }
        foreach (['2,100', '2100', 'Paid', 'Due'] as $money) {
            $this->assertStringNotContainsString($money, $html, "no payment amount: {$money}");
        }
        $this->assertStringContainsString('৳2,600', $html, 'the LIST price of the slot is shown');
        $this->assertStringContainsString('Saturday, 5 December 2026', $html);
    }

    public function test_the_json_has_exactly_slot_time_status_and_price(): void
    {
        $s = $this->staff();
        $this->bookSlot($s, '2026-12-05', 14, 500, ['name' => 'Secret Customer']);
        $json = $this->getJson('/api/public/slots?date=2026-12-05')->assertOk();
        $this->assertCount(16, $json->json());
        foreach ($json->json() as $row) {
            $this->assertSame(['slot_no', 'start', 'end', 'price', 'list_price', 'offer', 'hot', 'status'], array_keys($row));
        }
        $this->assertStringNotContainsString('Secret', $json->getContent());
        $this->assertStringNotContainsString('KT-', $json->getContent());
    }

    public function test_statuses_booked_held_maintenance_ended_and_a_void_frees_the_slot(): void
    {
        $s = $this->staff();
        $this->setPin();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);                                    // Booked
        app(HoldService::class)->create($this->staff(), '2026-12-05', 15);   // held shows as "In progress" (R77)
        $m = app(MaintenanceService::class)->blockDay($this->owner(), '2026-12-05', 'pitch care');  // 16 + 14,15 conflicts
        $rows = collect($this->getJson('/api/public/slots?date=2026-12-05')->json())->keyBy('slot_no');
        $this->assertSame('Booked', $rows[14]['status']);
        $this->assertSame('In progress', $rows[15]['status'], 'a held slot shows as In progress, not Booked (R77)');
        $this->assertSame('Unavailable', $rows[1]['status'], 'maintenance');
        $this->assertSame('Unavailable', $rows[16]['status']);
        $today = collect($this->getJson('/api/public/slots?date=2026-12-02')->json())->keyBy('slot_no');
        $this->assertSame('Ended', $today[10]['status'], '13:30-15:00 ended at 15:00');
        $this->assertSame('Available', $today[11]['status']);
        app(MaintenanceService::class)->releaseAll($this->owner(), $m['id']);
        app(BookingService::class)->void($s, $b->code, 'x', '482913');
        $rows = collect($this->getJson('/api/public/slots?date=2026-12-05')->json())->keyBy('slot_no');
        $this->assertSame('Available', $rows[14]['status'], 'a voided booking frees the slot');
    }

    public function test_the_date_window_is_today_to_60_days_and_day_61_is_refused(): void
    {
        $this->getJson('/api/public/slots?date=2026-12-02')->assertOk();
        $this->getJson('/api/public/slots?date=2027-01-31')->assertOk();                  // today + 60
        $this->getJson('/api/public/slots?date=2027-02-01')->assertStatus(422)->assertJsonPath('error.code', 'DATE_OUT_OF_RANGE');
        $this->getJson('/api/public/slots?date=2026-12-01')->assertStatus(422)->assertJsonPath('error.code', 'DATE_OUT_OF_RANGE');
        $this->getJson('/api/public/slots?date=garbage')->assertStatus(422);
        $this->getJson('/api/public/slots?date=2026-02-30')->assertStatus(422);
        $this->get('/?date=2030-01-01')->assertOk()->assertSee('Sunday, 31 January 2027')->assertDontSee('2030');
    }

    public function test_the_page_groups_slots_by_time_of_day_and_folds_ended_slots_away(): void
    {
        $this->get('/?date=2026-12-03')->assertSee('Night')->assertSee('Morning')->assertSee('Afternoon')->assertSee('Evening · prime time')->assertSee('PRIME');
        $r = $this->get('/')->assertOk();   // 15:00 today: the first 10 slots have ended and are folded away
        $r->assertSee('Afternoon')->assertSee('Evening · prime time')->assertSee('Earlier today')->assertSee('10 slots ended (12:00 am – 3:00 pm)')->assertSee('TOMORROW');
        $c = $r->getContent();
        $today = substr($c, 0, (int) strpos($c, 'class="nd-tag"'));
        $this->assertStringNotContainsString('<h3 class="disp">Night</h3>', $today, 'today shows no Night group (it is over)');
        $this->assertStringNotContainsString('<h3 class="disp">Morning</h3>', $today);
        $this->assertStringContainsString('<h3 class="disp">Night</h3><span>12:00 am – 6:00 am · tomorrow</span>', $c, 'the early slots come back as tomorrow\'s');
        $this->assertStringContainsString('<details class="pub-ended">', $r->getContent());
        $this->get('/?date=2026-12-03')->assertDontSee('Earlier today');
    }

    public function test_the_phone_number_on_the_call_button_is_the_one_the_owner_entered(): void
    {
        $this->get('/')->assertSee('Call or visit the turf')->assertDontSee('tel:');
        app(Settings::class)->set('contact_phone', '01711 000 000', $this->owner());
        $this->get('/')->assertSee('Call 01711 000 000')->assertSee('href="tel:01711000000"', false)->assertDontSee('Call or visit the turf');
        app(Settings::class)->set('contact_phone', '<script>alert(1)</script>', $this->owner());
        $this->get('/')->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_the_public_pages_are_rate_limited_and_send_security_headers(): void
    {
        $r = $this->get('/');
        $r->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString('frame-src https://www.youtube-nocookie.com', $r->headers->get('Content-Security-Policy'));
        // the browser also applies form-action to the redirect after the Pay form: every gateway page must be listed or the button seems dead (EPS, Dec 2026)
        foreach (['https://*.bkash.com', 'https://securepay.sslcommerz.com', 'https://eps.com.bd', 'https://*.eps.com.bd'] as $host) {
            $this->assertMatchesRegularExpression('/form-action [^;]*'.preg_quote($host, '/').'/', (string) $r->headers->get('Content-Security-Policy'));
        }
        for ($i = 0; $i < 59; $i++) {
            $this->getJson('/api/live');
        }
        $this->getJson('/api/live')->assertStatus(429);
    }

    public function test_no_external_requests_are_made_by_the_public_pages(): void
    {
        foreach (['/', '/feed', '/live'] as $u) {
            $html = $this->get($u)->getContent();
            $this->assertDoesNotMatchRegularExpression('#(src|href)="https?://(?!(www\.)?youtube-nocookie\.com)(?!localhost|127\.0\.0\.1)#', $html, $u);
        }
        $css = file_get_contents(public_path('css/public.css'));
        $this->assertStringNotContainsString('fonts.googleapis.com', $css);
        $this->assertFileExists(public_path('fonts/barlow-condensed-latin-700-normal.woff2'));
    }

    // ---- news ----
    public function test_the_public_sees_published_posts_newest_first_and_hidden_ones_disappear(): void
    {
        $this->nowIs('2026-12-01 09:00:00');
        $a = $this->news(['title' => 'First post']);
        $this->nowIs('2026-12-02 09:00:00');
        $b = $this->news(['title' => 'Second post', 'body' => str_repeat('Long story. ', 40)]);
        $html = $this->get('/feed')->assertOk()->assertSee('Second post')->assertSee('First post')->assertSee('Latest')->assertSee('Read more')->getContent();
        $this->assertLessThan(strpos($html, 'First post'), strpos($html, 'Second post'), 'newest first');
        app(NewsService::class)->setPublished($this->owner(), $b, false);
        $this->get('/feed')->assertDontSee('Second post')->assertSee('First post');
        app(NewsService::class)->setPublished($this->owner(), $b, true);
        $this->get('/feed')->assertSee('Second post');
        $this->assertSame(2, DB::table('news_posts')->count(), 'never deleted');
    }

    public function test_only_the_owner_writes_news_and_everything_is_audited(): void
    {
        $o = $this->owner();
        $this->actingAs($this->staff())->get('/admin/feed')->assertForbidden();
        $this->actingAs($this->staff())->post('/admin/feed', ['title' => 'x', 'body' => 'y'])->assertForbidden();
        $this->actingAs($this->pos())->get('/admin/feed')->assertForbidden();
        $this->actingAs($o)->post('/admin/feed', ['title' => 'Match day', 'body' => 'Fixtures soon.', 'image' => 'https://example.com/a.jpg'])->assertSessionHas('status');
        $id = (int) DB::table('news_posts')->value('id');
        $this->actingAs($o)->post("/admin/feed/{$id}", ['title' => 'Match day!', 'body' => 'Fixtures out.', 'image' => ''])->assertSessionHas('status');
        $this->actingAs($o)->post("/admin/feed/{$id}/unpublish")->assertSessionHas('status');
        $this->actingAs($o)->post("/admin/feed/{$id}/publish")->assertSessionHas('status');
        foreach (['news.create', 'news.update', 'news.unpublish', 'news.publish'] as $a) {
            $this->assertDatabaseHas('audit_logs', ['action' => $a, 'subject_id' => $id]);
        }
        $this->assertNull(DB::table('news_posts')->find($id)->image_url);
        $this->actingAs($o)->get('/admin/feed')->assertOk()->assertSee('Match day!');
    }

    public function test_news_validation_and_the_image_must_be_https(): void
    {
        $svc = app(NewsService::class);
        $bad = [['title' => '', 'body' => 'x'], ['title' => str_repeat('a', 101), 'body' => 'x'], ['title' => 'x', 'body' => ''], ['title' => 'x', 'body' => str_repeat('a', 2001)],
            ['title' => 'x', 'body' => 'y', 'image' => 'http://example.com/a.jpg'], ['title' => 'x', 'body' => 'y', 'image' => 'javascript:alert(1)'], ['title' => 'x', 'body' => 'y', 'image' => 'data:image/png;base64,AAAA'],
            ['title' => 'x', 'body' => 'y', 'image' => 'not a link'], ['title' => 'x', 'body' => 'y', 'image' => 'https://example.com/'.str_repeat('a', 300)]];
        foreach ($bad as $in) {
            try {
                $svc->create($this->owner(), $in);
                $this->fail('accepted '.json_encode($in));
            } catch (BookingException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, DB::table('news_posts')->count());
        $this->assertIsInt($svc->create($this->owner(), ['title' => str_repeat('a', 100), 'body' => str_repeat('b', 2000), 'image' => 'https://example.com/ok.png']));
    }

    public function test_news_text_is_escaped_and_pictures_load_without_a_referrer(): void
    {
        $this->news(['title' => '<script>alert(1)</script>', 'body' => '<img src=x onerror=alert(1)> hello', 'image' => 'https://example.com/pic.jpg']);
        $html = $this->get('/feed')->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('src="https://example.com/pic.jpg"', $html);
        $this->assertStringContainsString('referrerpolicy="no-referrer"', $html);
    }

    // ---- live ----
    public function test_the_public_never_gets_the_stream_link_unless_it_is_live_and_allowed(): void
    {
        $o = $this->owner();
        $live = app(LiveService::class);
        $live->setStreamUrl($o, 'https://www.youtube.com/watch?v=dQw4w9WgXcQ');
        $html = fn () => $this->get('/live')->getContent();
        $this->assertStringNotContainsString('dQw4w9WgXcQ', $html(), 'link saved but nothing switched on');
        $live->setPublicLive($o, true);
        $this->assertStringNotContainsString('dQw4w9WgXcQ', $html(), 'allowed but the camera is off');
        $this->assertSame(['live' => false, 'embed' => null], $this->getJson('/api/live')->json());
        $live->setCameraLive($o, true);
        $this->assertStringContainsString('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $html());
        $this->assertTrue($this->getJson('/api/live')->json('live'));
        $this->get('/')->assertSee('LIVE');
        $live->setPublicLive($o, false);
        $this->assertStringNotContainsString('dQw4w9WgXcQ', $html(), 'the Owner turned public viewing off');
        $this->assertStringNotContainsString('dQw4w9WgXcQ', $this->getJson('/api/live')->getContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'live.public']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'live.camera']);
    }

    public function test_youtube_links_are_parsed_and_anything_else_is_refused(): void
    {
        $id = 'dQw4w9WgXcQ';
        foreach (["https://www.youtube.com/watch?v={$id}", "https://youtube.com/watch?feature=x&v={$id}&t=3", "https://youtu.be/{$id}", "https://www.youtube.com/live/{$id}", "https://www.youtube.com/embed/{$id}", $id, "https://m.youtube.com/watch?v={$id}"] as $ok) {
            $this->assertSame("https://www.youtube-nocookie.com/embed/{$id}?rel=0&modestbranding=1", LiveService::embedFrom($ok), $ok);
        }
        foreach (['http://www.youtube.com/watch?v='.$id, "https://evil.example/watch?v={$id}", "https://youtube.com.evil.example/watch?v={$id}", 'javascript:alert(1)', 'shortid', "https://www.youtube.com/watch?v={$id}x", ''] as $bad) {
            $this->assertNull(LiveService::embedFrom($bad), $bad);
        }
        $this->expectException(BookingException::class);
        app(LiveService::class)->setStreamUrl($this->owner(), 'https://evil.example/x');
    }

    public function test_only_the_owner_controls_live(): void
    {
        $this->actingAs($this->staff())->get('/admin/live')->assertForbidden();
        $this->actingAs($this->staff())->post('/admin/live', ['camera_live' => '1'])->assertForbidden();
        $this->actingAs($this->owner())->post('/admin/live', ['camera_live' => '1', 'public_live_enabled' => '1', 'stream_url' => 'https://youtu.be/dQw4w9WgXcQ'])->assertSessionHas('status');
        $this->actingAs($this->owner())->get('/admin/live')->assertOk()->assertSee('LIVE now');
        $this->assertTrue($this->getJson('/api/live')->json('live'));
    }

    // ---------- always 16 coming slots on the board (R65) ----------
    public function test_late_in_the_day_the_board_goes_on_into_tomorrow_under_a_clear_heading(): void
    {
        $this->nowIs('2026-12-02 22:40:00');                    // slot 16 (10:30 pm - 12:00 am) is running: only one slot of today is left
        app(Settings::class)->set('online_booking_enabled', true);
        config(['payment.driver' => 'fake', 'payment.allow_fake_in_production' => true]);
        $h = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('TOMORROW', $h);
        $this->assertStringContainsString('Thursday, 3 December 2026', $h);
        $this->assertStringContainsString('The first 15 slots of tomorrow', $h);
        $this->assertSame(31, substr_count($h, 'data-pub-slot='), '15 ended slots folded away + one of today + fifteen of tomorrow');
        $this->assertSame(15, substr_count($h, 'ps ended'), 'the ended ones are only inside "Earlier today"');
        $this->assertSame(16, substr_count($h, 'data-pub-slot=') - substr_count($h, 'ps ended'), 'sixteen coming slots are on the board');
        $this->assertStringContainsString('Thu, 3 Dec 2026', $h, 'each card says its own day');
        $this->assertStringContainsString('href="'.url('/book/2026-12-03/1').'"', $h, 'a tomorrow slot books tomorrow, not today');
        $this->assertStringContainsString('href="'.url('/book/2026-12-02/16').'"', $h);
        // the heading comes after today's slot and before tomorrow's
        $mark = strpos($h, 'class="nd-tag"');
        $this->assertLessThan($mark, strpos($h, 'data-pub-slot="16"'), 'today\'s last slot is above the heading');
        $this->assertNotFalse(strpos($h, 'data-pub-slot="1"', $mark), 'slot 1 of tomorrow comes after the heading');

    }

    public function test_early_in_the_day_or_on_another_date_there_is_no_tomorrow_block_and_a_booked_tomorrow_slot_shows_as_booked(): void
    {
        $this->nowIs('2026-12-02 00:20:00');                    // slot 1 is running: 16 slots are still ahead
        $this->assertStringNotContainsString('class="nd-tag"', $this->get('/')->getContent());
        $this->nowIs('2026-12-02 21:00:00');
        $this->assertStringNotContainsString('class="nd-tag"', $this->get('/?date=2026-12-05')->getContent(), 'another day shows its own 16 slots only');
        $this->bookSlot($this->staff(), '2026-12-03', 2, 500);
        $h = $this->get('/')->getContent();
        $tomorrow = substr($h, (int) strpos($h, 'class="nd-tag"'));
        $this->assertMatchesRegularExpression('/SLOT 02.*?pill booked">Booked/s', $tomorrow);
        $this->assertStringNotContainsString('Secret', $h);
        $this->assertStringNotContainsString('KT-', $h, 'still no booking number or customer on the public page');
    }

    public function test_the_turf_in_khulna_tab_comes_after_live_and_the_home_block_is_the_themed_card(): void
    {
        $h = $this->get('/')->getContent();
        $nav = substr($h, (int) strpos($h, '<nav class="public-nav"'), 1800);
        $this->assertLessThan(strpos($nav, '>About<'), strpos($nav, 'LIVE') ?: strpos($nav, 'Live'));
        $this->assertGreaterThan(strpos($nav, '>Store<'), strpos($nav, '>About<'));
        $this->assertStringNotContainsString('Turf in Khulna</a>', $nav, 'the short name keeps the menu on one line');
        $this->assertStringContainsString('class="seo-card"', $h);
        foreach (['7-a-side', 'Floodlit', '24 hours', '16 slots'] as $tile) {
            $this->assertStringContainsString('>'.$tile.'</b>', $h);
        }
        $this->assertStringContainsString('খুলনা টার্ফ', $h);
        app(Settings::class)->set('turf_address', '40-41, M A Bari Road, 9100, Khulna,');
        $this->assertStringContainsString('Khulna</b>', $this->get('/')->getContent());
        $this->assertStringNotContainsString('Khulna,</b>', $this->get('/')->getContent(), 'a trailing comma is not printed');
    }
}
