<?php

namespace App\Support;

use App\Models\Turf;
use App\Services\Online\OnlineBookingService;
use App\Services\PriceService;
use App\Services\Settings;

/**
 * Search-engine facts for the PUBLIC pages (R63): the page title and description, the one canonical address, the social-share tags
 * and the structured data (JSON-LD) that tell Google "this is a football turf in Khulna, Bangladesh, open 24 hours, here is the address, the phone and the price".
 * Only facts the system really knows are written; nothing is invented (no fake ratings, no features we do not have).
 */
final class Seo
{
    public const INDEXABLE = ['public.slots', 'public.slots.alias', 'public.news', 'public.store', 'public.live', 'public.about', 'seo.sitemap', 'seo.robots'];

    public static function page(string $route): array
    {
        $s = app(Settings::class);
        $from = self::lowest();
        $price = $from > 0 ? ' Slots from ৳'.number_format($from).' for 90 minutes.' : '';
        $pages = [
            'public.slots' => ['/', 'Khulna Turf | Football Turf in Khulna, Bangladesh: Book Online', 'Khulna Turf is a floodlit 7-a-side football turf in Khulna, Bangladesh, open 24 hours.'.$price.' See free slots and book your match online.'],
            'public.about' => ['/turf-in-khulna', 'Football Turf in Khulna: Prices, Location & Booking | Khulna Turf', 'Looking for a football turf in Khulna? Khulna Turf: floodlit 7-a-side pitch, open 24 hours, 16 slots a day.'.$price.' Address, opening hours and how to book.'],
            'public.news' => ['/feed', 'News, Offers & Tournaments | Khulna Turf, Khulna', 'The latest news, offers, tournaments and match stories from Khulna Turf, the 7-a-side football turf in Khulna, Bangladesh.'],
            'public.store' => ['/store', 'Turf Store: Balls, Drinks & Match Gear | Khulna Turf, Khulna', 'What the Khulna Turf store has: balls, drinks and match-day gear, with prices, at the football turf in Khulna, Bangladesh.'],
            'public.live' => ['/live', 'Watch Live Football from Khulna Turf | Khulna, Bangladesh', 'Watch live 7-a-side football matches from Khulna Turf in Khulna, Bangladesh, when the camera is live.'],
        ];
        $key = $route === 'public.slots.alias' ? 'public.slots' : $route;
        [$path, $title, $desc] = $pages[$key] ?? $pages['public.slots'];
        $og = asset('img/og-khulna-turf.jpg');

        return [
            'title' => $title, 'description' => $desc, 'canonical' => url($path), 'image' => $og, 'key' => $key,
            'gsc' => trim((string) $s->get('seo_google_token')), 'bing' => trim((string) $s->get('seo_bing_token')),
            'jsonld' => self::jsonLd($key, $path),
        ];
    }

    /** The lowest regular price on the weekly table (no one-day offers). 0 if unknown. */
    public static function lowest(): int
    {
        try {
            return app(PriceService::class)->regularLowest(Turf::main()->id);
        } catch (\Throwable) {
            return 0;
        }
    }

    private static function highest(): int
    {
        try {
            return max(array_map('max', app(PriceService::class)->matrix(Turf::main()->id)));
        } catch (\Throwable) {
            return 0;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public static function jsonLd(string $key, string $path): array
    {
        $s = app(Settings::class);
        $info = $s->publicInfo();
        $home = url('/');
        $out = [['@context' => 'https://schema.org', '@type' => 'WebSite', '@id' => $home.'#website', 'url' => $home, 'name' => 'Khulna Turf', 'inLanguage' => 'en', 'publisher' => ['@id' => $home.'#turf']]];
        if (in_array($key, ['public.slots', 'public.about'], true)) {
            $out[] = self::business($s, $info);
        }
        if ($key !== 'public.slots') {
            $crumb = ['public.about' => 'Football turf in Khulna', 'public.news' => 'News and offers', 'public.store' => 'Store', 'public.live' => 'Live'][$key] ?? 'Khulna Turf';
            $out[] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Khulna Turf', 'item' => $home], ['@type' => 'ListItem', 'position' => 2, 'name' => $crumb, 'item' => url($path)]]];
        }
        if ($key === 'public.about') {
            $out[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn ($f) => ['@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']]], self::faq())];
        }

        return $out;
    }

    private static function business(Settings $s, array $info): array
    {
        $home = url('/');
        $phone = trim((string) $s->get('contact_phone'));
        $tel = $phone !== '' && ($n = Phone::normalize($phone)) ? '+88'.$n : null;
        $same = array_values(array_filter([self::social($s, 'seo_facebook'), self::social($s, 'seo_instagram'), self::social($s, 'seo_youtube'), self::social($s, 'seo_tiktok')]));
        $lat = trim((string) $s->get('seo_lat'));
        $lng = trim((string) $s->get('seo_lng'));
        $from = self::lowest();
        $to = self::highest();
        $b = [
            '@context' => 'https://schema.org', '@type' => ['SportsActivityLocation', 'LocalBusiness'], '@id' => $home.'#turf', 'name' => 'Khulna Turf', 'alternateName' => ['Khulna Turf Club', 'খুলনা টার্ফ'],
            'url' => $home, 'logo' => asset('img/khulna-turf-logo.png'), 'image' => [asset('img/og-khulna-turf.jpg')],
            'description' => 'Floodlit 7-a-side football turf in Khulna, Bangladesh, open 24 hours with 16 booking slots of 90 minutes a day.',
            'sport' => 'Football', 'areaServed' => ['@type' => 'City', 'name' => 'Khulna'], 'currenciesAccepted' => 'BDT',
            'address' => ['@type' => 'PostalAddress', 'streetAddress' => (string) $info['address'], 'addressLocality' => 'Khulna', 'addressRegion' => 'Khulna Division', 'addressCountry' => 'BD'],
            'openingHoursSpecification' => [['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'], 'opens' => '00:00', 'closes' => '23:59']],
            'amenityFeature' => [['@type' => 'LocationFeatureSpecification', 'name' => 'Floodlights', 'value' => true], ['@type' => 'LocationFeatureSpecification', 'name' => '7-a-side pitch', 'value' => true]],
            'isAccessibleForFree' => false, 'publicAccess' => true,
        ];
        if ($info['address'] === '') {
            unset($b['address']['streetAddress']);
        }
        if ($from > 0) {
            $b['priceRange'] = 'BDT '.$from.($to > $from ? '-'.$to : '');
        }
        if ($tel) {
            $b['telephone'] = $tel;
        }
        if ($info['map']) {
            $b['hasMap'] = $info['map'];
        }
        if (is_numeric($lat) && is_numeric($lng)) {
            $b['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => (float) $lat, 'longitude' => (float) $lng];
        }
        if ($same !== []) {
            $b['sameAs'] = $same;
        }
        $b['potentialAction'] = ['@type' => 'ReserveAction', 'target' => ['@type' => 'EntryPoint', 'urlTemplate' => $home, 'inLanguage' => 'en', 'actionPlatform' => ['http://schema.org/DesktopWebPlatform', 'http://schema.org/MobileWebPlatform']], 'result' => ['@type' => 'Reservation', 'name' => 'Book a turf slot']];

        return $b;
    }

    private static function social(Settings $s, string $key): ?string
    {
        $v = trim((string) $s->get($key));

        return $v !== '' && str_starts_with($v, 'https://') ? $v : null;
    }

    /** The questions shown on the Turf in Khulna page AND written into its FAQ data, word for word. @return array<int,array{q:string,a:string}> */
    public static function faq(): array
    {
        $s = app(Settings::class);
        $info = $s->publicInfo();
        $from = self::lowest();
        $phone = trim((string) $s->get('contact_phone'));
        $online = false;
        try {
            $online = (bool) app(OnlineBookingService::class)->availability()['open'];
        } catch (\Throwable) {
        }

        return [
            ['q' => 'Where is Khulna Turf?', 'a' => $info['address'] !== '' ? 'Khulna Turf is at '.$info['address'].', Khulna, Bangladesh.'.($info['map'] ? ' Use the Google Maps button on this page for directions.' : '') : 'Khulna Turf is a football turf in Khulna, Bangladesh. The exact address and the map are at the bottom of this page.'],
            ['q' => 'How much does it cost to book a football turf in Khulna?', 'a' => ($from > 0 ? 'A 90-minute slot at Khulna Turf starts from ৳'.number_format($from).'. ' : '').'The price depends on the day and the time (evening and weekend slots cost more). Today\'s exact price for every slot is on the Slots page.'],
            ['q' => 'What are the opening hours of Khulna Turf?', 'a' => 'Khulna Turf is open 24 hours. The day has 16 slots of 90 minutes each, from 12:00 am to 12:00 am.'],
            ['q' => 'What size is the pitch and how many players can play?', 'a' => 'Khulna Turf is a 7-a-side football pitch: seven players in each team.'],
            ['q' => 'Is the turf floodlit for night matches?', 'a' => 'Yes. The pitch has floodlights, so evening and night matches are possible.'],
            ['q' => 'How do I book a slot at Khulna Turf?', 'a' => $online ? 'Open the Slots page, pick the day, tap a free slot and pay online to confirm it. You can also call '.($phone !== '' ? $phone : 'the turf').' to book.' : 'Open the Slots page to see which slots are free, then call '.($phone !== '' ? $phone : 'the turf').' to book your slot.'],
            ['q' => 'Can I watch matches from Khulna Turf live?', 'a' => 'Yes. When the camera is live, the Live page shows the match.'],
        ];
    }
}
