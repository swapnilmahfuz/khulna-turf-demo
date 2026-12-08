<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** robots.txt and sitemap.xml, always with this website's own address (R63). */
class SeoController extends Controller
{
    public function robots(): Response
    {
        $txt = "User-agent: *\nAllow: /\n"
            ."Disallow: /dashboard\nDisallow: /login\nDisallow: /staff\nDisallow: /settings\nDisallow: /admin\nDisallow: /bookings\nDisallow: /reservations\nDisallow: /calendar\nDisallow: /api/\n"
            ."Disallow: /book/\nDisallow: /pay/\nDisallow: /v/\nDisallow: /t/\nDisallow: /watch\nDisallow: /install.php\n\n"
            .'Sitemap: '.url('/sitemap.xml')."\n";

        return response($txt, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function sitemap(): Response
    {
        $news = DB::table('news_posts')->where('is_published', true)->max('published_at');
        $pages = [['/', 'daily', '1.0', now()->format('Y-m-d')], ['/turf-in-khulna', 'monthly', '0.9', null], ['/feed', 'weekly', '0.7', $news ? substr((string) $news, 0, 10) : null], ['/live', 'daily', '0.5', null], ['/store', 'monthly', '0.5', null]];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($pages as [$path, $freq, $prio, $mod]) {
            $xml .= '  <url><loc>'.htmlspecialchars(url($path), ENT_XML1).'</loc>'.($mod ? '<lastmod>'.$mod.'</lastmod>' : '').'<changefreq>'.$freq.'</changefreq><priority>'.$prio.'</priority></url>'."\n";
        }

        return response($xml.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
