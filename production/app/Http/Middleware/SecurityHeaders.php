<?php

namespace App\Http\Middleware;

use App\Support\Seo;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('app.force_https') && ! in_array($request->getHost(), ['localhost', '127.0.0.1'], true)) {
            URL::forceScheme('https');   // every address the page writes is https://, even if this request came in over http (R64)
        }
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('X-Frame-Options', 'DENY');
        if (config('app.force_https') && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=604800');   // a week: browsers go straight to https; short on purpose until the Owner is sure everything works
        }
        // only the public pages may be found in Google; the staff pages, tickets, payment pages and APIs never (R63)
        if (! in_array((string) $request->route()?->getName(), Seo::INDEXABLE, true)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
        $response->headers->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data: blob: https:; style-src 'self' 'unsafe-inline'; font-src 'self'; frame-src https://www.youtube-nocookie.com; frame-ancestors 'none'; base-uri 'self'; form-action 'self' https://sandbox.sslcommerz.com https://securepay.sslcommerz.com https://*.bkash.com https://eps.com.bd https://*.eps.com.bd");

        return $response;
    }
}
