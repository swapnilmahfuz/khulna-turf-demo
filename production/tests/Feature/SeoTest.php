<?php

namespace Tests\Feature;

use App\Services\Settings;
use App\Support\Seo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** Search-engine basics for the public site (R63): titles, canonical, share tags, structured data, sitemap, robots, noindex for private pages. */
class SeoTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
        $s = app(Settings::class);
        $s->set('turf_address', 'Boyra Main Road, Khulna');
        $s->set('map_link', 'https://maps.app.goo.gl/abc123');
        $s->set('contact_phone', '01711111111');
    }

    /** @return array<int,array<string,mixed>> */
    private function ld(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return array_map(fn ($j) => json_decode($j, true, 512, JSON_THROW_ON_ERROR), $m[1]);
    }

    private function page(string $url): string
    {
        return $this->get($url)->assertOk()->getContent();
    }

    public function test_the_home_page_says_khulna_turf_football_turf_in_khulna_bangladesh_in_the_places_google_reads(): void
    {
        $h = $this->page('/');
        $this->assertMatchesRegularExpression('#<title>Khulna Turf \| Football Turf in Khulna, Bangladesh[^<]*</title>#', $h);
        $this->assertMatchesRegularExpression('#<meta name="description" content="[^"]*football turf in Khulna, Bangladesh[^"]*open 24 hours[^"]*">#i', $h);
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/').'">', $h);
        $this->assertStringContainsString('<meta name="robots" content="index,follow', $h);
        $this->assertStringContainsString('<meta property="og:image" content="'.asset('img/og-khulna-turf.jpg').'">', $h);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $h);
        $this->assertStringContainsString('<html lang="en">', $h);
        $this->assertStringContainsString('rel="preload"', $h);
        $this->assertFileExists(public_path('img/og-khulna-turf.jpg'));
        [$w, $hh] = getimagesize(public_path('img/og-khulna-turf.jpg'));
        $this->assertSame([1200, 630], [$w, $hh]);
    }

    public function test_the_canonical_address_ignores_the_date_and_the_slots_alias_so_google_sees_one_page(): void
    {
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/').'">', $this->page('/?date=2026-12-05'));
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/').'">', $this->page('/slots'));
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/feed').'">', $this->page('/feed'));
        $titles = [];
        foreach (['/', '/turf-in-khulna', '/feed', '/store', '/live'] as $u) {
            preg_match('#<title>(.*?)</title>#', $this->page($u), $m);
            $titles[] = $m[1];
            $this->assertStringContainsString('Khulna', $m[1], $u);
            $this->assertLessThanOrEqual(75, mb_strlen(html_entity_decode($m[1])), $u.' title is short enough');
        }
        $this->assertSame($titles, array_values(array_unique($titles)), 'every page has its own title');
    }

    public function test_the_structured_data_is_valid_and_has_only_real_facts(): void
    {
        $blocks = $this->ld($this->page('/'));
        $types = array_map(fn ($b) => is_array($b['@type']) ? $b['@type'][0] : $b['@type'], $blocks);
        $this->assertContains('WebSite', $types);
        $biz = collect($blocks)->first(fn ($b) => is_array($b['@type'] ?? null));
        $this->assertSame(['SportsActivityLocation', 'LocalBusiness'], $biz['@type']);
        $this->assertSame('Khulna Turf', $biz['name']);
        $this->assertSame('Boyra Main Road, Khulna', $biz['address']['streetAddress']);
        $this->assertSame(['Khulna', 'BD'], [$biz['address']['addressLocality'], $biz['address']['addressCountry']]);
        $this->assertSame('+8801711111111', $biz['telephone']);
        $this->assertSame('https://maps.app.goo.gl/abc123', $biz['hasMap']);
        $this->assertSame(['00:00', '23:59'], [$biz['openingHoursSpecification'][0]['opens'], $biz['openingHoursSpecification'][0]['closes']]);
        $this->assertCount(7, $biz['openingHoursSpecification'][0]['dayOfWeek']);
        $this->assertMatchesRegularExpression('/^BDT \d+(-\d+)?$/', $biz['priceRange']);
        $this->assertArrayNotHasKey('aggregateRating', $biz, 'no invented ratings');
        $this->assertArrayNotHasKey('review', $biz);
        $this->assertArrayNotHasKey('geo', $biz, 'no map point until the Owner types one');
        $this->assertArrayNotHasKey('sameAs', $biz);
    }

    public function test_the_owner_adds_social_pages_the_map_point_and_the_search_console_code(): void
    {
        $o = $this->owner();
        $this->actingAs($o)->post('/settings/seo', ['seo_google_token' => 'AbC_123-xyz', 'seo_facebook' => 'https://www.facebook.com/khulnaturf', 'seo_instagram' => 'https://www.instagram.com/khulnaturf', 'seo_youtube' => 'https://www.youtube.com/@khulnaturf', 'seo_lat' => '22.8456', 'seo_lng' => '89.5403'])
            ->assertSessionHas('status')->assertRedirect(route('settings').'#seo-card');
        auth()->logout();
        $h = $this->page('/');
        $this->assertStringContainsString('<meta name="google-site-verification" content="AbC_123-xyz">', $h);
        $biz = collect($this->ld($h))->first(fn ($b) => is_array($b['@type'] ?? null));
        $this->assertSame(['https://www.facebook.com/khulnaturf', 'https://www.instagram.com/khulnaturf', 'https://www.youtube.com/@khulnaturf'], $biz['sameAs']);
        $this->assertSame([22.8456, 89.5403], [$biz['geo']['latitude'], $biz['geo']['longitude']]);
        // bad input is refused and nothing odd reaches the page
        foreach ([['seo_google_token' => '"><script>x</script>'], ['seo_facebook' => 'http://insecure.example'], ['seo_facebook' => 'javascript:alert(1)'], ['seo_lat' => '200'], ['seo_lng' => 'abc']] as $bad) {
            $this->actingAs($o)->post('/settings/seo', $bad)->assertSessionHasErrors();
        }
        $this->actingAs($this->staff())->post('/settings/seo', ['seo_facebook' => 'https://x.example'])->assertForbidden();
    }

    public function test_the_turf_in_khulna_page_has_real_content_and_its_faq_matches_the_data_word_for_word(): void
    {
        $h = $this->page('/turf-in-khulna');
        $this->assertStringContainsString('Football turf', $h);
        $this->assertStringContainsString('7-a-side football turf in Khulna, Bangladesh', $h);
        $this->assertStringContainsString('Boyra Main Road, Khulna, Khulna, Bangladesh', $h);
        $this->assertStringContainsString('href="https://maps.app.goo.gl/abc123"', $h, 'the map button');
        $this->assertStringNotContainsString('The address and the map are at the bottom', $h, 'the address is in the text itself');
        $this->assertStringContainsString('খুলনায় ফুটবল টার্ফ', $h);
        $this->assertStringContainsString('<h1', $h);
        $this->assertSame(1, substr_count($h, '<h1'), 'one main heading');
        $faq = collect($this->ld($h))->firstWhere('@type', 'FAQPage');
        $this->assertGreaterThanOrEqual(6, count($faq['mainEntity']));
        foreach ($faq['mainEntity'] as $q) {
            $this->assertStringContainsString(htmlspecialchars($q['name'], ENT_QUOTES), $h, 'the question is visible');
            $this->assertStringContainsString(htmlspecialchars($q['acceptedAnswer']['text'], ENT_QUOTES), $h, 'the answer is visible');
        }
        $this->assertNotNull(collect($this->ld($h))->firstWhere('@type', 'BreadcrumbList'));
    }

    public function test_the_sitemap_and_robots_use_this_sites_own_address(): void
    {
        $x = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertNotFalse(simplexml_load_string($x), 'valid XML');
        foreach (['/', '/turf-in-khulna', '/feed', '/live', '/store'] as $p) {
            $this->assertStringContainsString('<loc>'.url($p).'</loc>', $x);
        }
        $this->assertStringNotContainsString('/dashboard', $x);
        $r = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertStringContainsString('Sitemap: '.url('/sitemap.xml'), $r);
        foreach (['/dashboard', '/login', '/settings', '/admin', '/bookings', '/book/', '/pay/', '/v/', '/api/'] as $p) {
            $this->assertStringContainsString('Disallow: '.$p, $r);
        }
        $this->assertStringContainsString('Allow: /', $r);
        $this->assertFileDoesNotExist(public_path('robots.txt'), 'the file would hide the generated one');
    }

    public function test_private_pages_are_never_offered_to_google_and_public_ones_are(): void
    {
        foreach (['/login', '/api/public/slots?date=2026-12-02', '/watch'] as $u) {
            $this->get($u)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        $this->actingAs($this->owner())->get('/dashboard')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->actingAs($this->owner())->get('/settings')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        auth()->logout();
        foreach (['/', '/slots', '/turf-in-khulna', '/feed', '/store', '/live', '/sitemap.xml', '/robots.txt'] as $u) {
            $this->get($u)->assertHeaderMissing('X-Robots-Tag');
        }
        $this->assertSame(['public.slots', 'public.slots.alias', 'public.news', 'public.store', 'public.live', 'public.about', 'seo.sitemap', 'seo.robots'], Seo::INDEXABLE);
    }

    public function test_the_page_text_for_search_is_in_the_lowest_regular_price_not_an_offer(): void
    {
        $from = Seo::lowest();
        $this->assertGreaterThan(0, $from);
        $this->assertStringContainsString('from ৳'.number_format($from), $this->page('/'));
        $this->assertStringContainsString('From ৳'.number_format($from), $this->page('/turf-in-khulna'));
    }

    public function test_the_icon_google_shows_next_to_the_result_is_real_and_linked(): void
    {
        $ico = public_path('favicon.ico');
        $this->assertGreaterThan(1000, filesize($ico), 'favicon.ico must not be an empty file');
        $this->assertSame("\x00\x00\x01\x00", substr((string) file_get_contents($ico), 0, 4), 'a real .ico');
        foreach (['img/icon-96.png' => 96, 'img/icon-192.png' => 192, 'img/icon-512.png' => 512, 'img/apple-touch-icon.png' => 180] as $f => $px) {
            [$w, $h] = getimagesize(public_path($f));
            $this->assertSame([$px, $px], [$w, $h], $f);
        }
        $h = $this->page('/');
        foreach (['favicon.ico', 'img/icon-192.png', 'img/apple-touch-icon.png', 'manifest.webmanifest'] as $f) {
            $this->assertStringContainsString(asset($f), $h, $f.' is linked');
        }
        $m = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Khulna Turf', $m['name']);
        $this->assertCount(3, $m['icons']);
        $robots = $this->get('/robots.txt')->getContent();
        $this->assertStringNotContainsString('Disallow: /img', $robots);
        $this->assertStringNotContainsString('Disallow: /favicon', $robots);
    }

    public function test_on_the_live_site_every_written_address_is_https_even_when_the_visit_came_in_over_http(): void
    {
        config(['app.force_https' => true]);
        $h = $this->get('http://khulnaturf.com/')->assertOk()->assertHeaderMissing('Strict-Transport-Security')->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="https://khulnaturf.com">', $h);
        $this->assertStringContainsString('content="https://khulnaturf.com/img/og-khulna-turf.jpg"', $h);
        $this->assertStringNotContainsString('http://khulnaturf.com', $h);
        $x = $this->get('http://khulnaturf.com/sitemap.xml')->getContent();
        $this->assertStringContainsString('<loc>https://khulnaturf.com</loc>', $x);
        $this->assertStringContainsString('Sitemap: https://khulnaturf.com/sitemap.xml', $this->get('http://khulnaturf.com/robots.txt')->getContent());
        // a real https visit also gets the "go straight to https" header
        $this->get('https://khulnaturf.com/')->assertHeader('Strict-Transport-Security', 'max-age=604800');
    }

    public function test_a_developers_computer_and_the_test_setup_are_left_alone(): void
    {
        $this->assertFalse(config('app.force_https'), 'off unless it is the live site (or FORCE_HTTPS=true)');
        config(['app.force_https' => true]);
        $h = $this->get('http://localhost/')->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="http://localhost">', $h, 'localhost stays http');
    }

    public function test_the_google_maps_button_on_the_about_page_has_visible_text_without_hovering(): void
    {
        $css = (string) file_get_contents(public_path('css/public.css'));
        $this->assertMatchesRegularExpression('/\.pub-btn\.ghost\{[^}]*color:#C8FF2E!important/', $css, 'beats the dark text rule of .pub-btn');
        $this->assertMatchesRegularExpression('/a\.pub-btn\.ghost:hover\{[^}]*background:#C8FF2E/', $css);
        $h = $this->page('/turf-in-khulna');
        $this->assertStringContainsString('class="pub-btn ghost"', $h);
        $this->assertStringContainsString('Open in Google Maps', $h);
    }
}
