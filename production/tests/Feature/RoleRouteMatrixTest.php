<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/**
 * Every route x every role, GENERATED from the routes themselves and docs/06 (PermissionMatrixTest::DOC).
 * A route is public (listed below), or it needs a login AND a permission / role check. Nothing is left open by accident.
 */
class RoleRouteMatrixTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    /** Routes anyone may open without logging in (docs/06 "Public"). */
    private const PUBLIC = ['up', '/', '', 'slots', 'news', 'feed', 'store', 'live', 'turf-in-khulna', 'robots.txt', 'sitemap.xml', 'api/public/slots', 'api/live', 'tv/{token}', 'api/scoreboard/{token}', 'login', 'my-slots', 'v/{token}', 'watch', 'watch/session', 'watch/logout', 'api/watch/status', 'api/device/commands', 'api/device/heartbeat', 'book/{date}/{slot}', 'book', 'pay/result/{token}', 'pay/continue/{token}', 'pay/release/{token}', 'pay/success/{token}', 'pay/fail/{token}', 'pay/cancel/{token}', 'pay/ipn', 'pay/bkash/{token}', 'pay/fake/{token}', 'pay/fake/{token}/{outcome}', 'ticket/{token}', 'ticket/{token}/image.svg'];

    /** Any logged-in person (no special permission). */
    private const ANY_LOGGED_IN = ['dashboard', 'logout', 'help', 'help/faq.json', 'profile', 'profile/photo', 'profile/photo/remove'];   // help and my own profile picture: everybody who is logged in

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    /** @return array<int,Route> */
    private function routes(): array
    {
        return array_values(array_filter(app('router')->getRoutes()->getRoutes(), fn (Route $r) => ! str_starts_with($r->uri(), '_') && ! str_starts_with($r->uri(), 'storage/')));
    }

    private function fill(string $uri): string
    {
        $uri = preg_replace('/\{code\}/', 'KT-000001', $uri);
        $uri = preg_replace('/\{token\}/', str_repeat('a', 32), $uri);
        $uri = preg_replace('/\{date\}/', '2026-12-09', $uri);

        return '/'.ltrim(preg_replace('/\{[a-z]+\}/', '1', $uri), '/');
    }

    private function permissionOf(Route $r): ?string
    {
        foreach ($r->gatherMiddleware() as $m) {
            if (is_string($m) && str_starts_with($m, 'can:')) {
                return substr($m, 4);
            }
        }

        return null;
    }

    private function rolesOf(Route $r): ?array
    {
        foreach ($r->gatherMiddleware() as $m) {
            if (is_string($m) && str_starts_with($m, 'role:')) {
                return explode(',', substr($m, 5));
            }
        }

        return null;
    }

    private function has(Route $r, string $mw): bool
    {
        return in_array($mw, array_map(fn ($m) => is_string($m) ? $m : '', $r->gatherMiddleware()), true);
    }

    public function test_every_route_is_public_or_needs_login_and_a_permission(): void
    {
        $checked = 0;
        foreach ($this->routes() as $r) {
            if (in_array($r->uri(), self::PUBLIC, true)) {
                continue;
            }
            $checked++;
            $name = implode('|', $r->methods()).' /'.$r->uri();
            $guest = in_array('guest', $r->gatherMiddleware(), true);
            if ($guest) {
                continue;
            }
            $this->assertTrue($this->has($r, 'auth'), "{$name} must need a login");
            if (! in_array($r->uri(), self::ANY_LOGGED_IN, true)) {
                $this->assertTrue($this->permissionOf($r) !== null || $this->rolesOf($r) !== null, "{$name} must have a permission or role check");
            }
        }
        $this->assertGreaterThan(60, $checked, 'the generated matrix really covers the routes');
    }

    public function test_every_permission_checked_by_a_route_is_a_row_of_the_permission_document(): void
    {
        foreach ($this->routes() as $r) {
            if ($key = $this->permissionOf($r)) {
                $this->assertArrayHasKey($key, PermissionMatrixTest::DOC, "/{$r->uri()} uses {$key}, which is not in docs/06");
            }
        }
    }

    public function test_guests_are_sent_to_login_from_every_protected_route(): void
    {
        foreach ($this->routes() as $r) {
            if (in_array($r->uri(), self::PUBLIC, true) || in_array('guest', $r->gatherMiddleware(), true)) {
                continue;
            }
            foreach (array_diff($r->methods(), ['HEAD']) as $method) {
                $res = $this->call($method, $this->fill($r->uri()));
                $this->assertContains($res->getStatusCode(), [302, 401], "guest {$method} /{$r->uri()} answered {$res->getStatusCode()}");
                if ($res->getStatusCode() === 302) {
                    $this->assertStringEndsWith('/login', $res->headers->get('Location'), "/{$r->uri()}");
                }
            }
        }
    }

    public function test_every_role_gets_exactly_what_the_document_allows_on_every_route(): void
    {
        $users = ['owner' => $this->owner(), 'staff' => $this->staff(), 'pos_operator' => $this->pos()];
        $matrix = PermissionMatrixTest::DOC;
        $count = 0;
        foreach ($this->routes() as $r) {
            $key = $this->permissionOf($r);
            $roles = $this->rolesOf($r);
            if ($key === null && $roles === null) {
                continue;
            }
            foreach (array_diff($r->methods(), ['HEAD']) as $method) {
                foreach ($users as $role => $user) {
                    $allowed = $key !== null ? $matrix[$key][array_search($role, ['owner', 'staff', 'pos_operator'], true)] !== 'n' : in_array($role, $roles, true);
                    $res = $this->actingAs($user)->call($method, $this->fill($r->uri()));
                    $code = $res->getStatusCode();
                    $count++;
                    if ($allowed) {
                        $this->assertNotSame(403, $code, "{$role} should be allowed {$method} /{$r->uri()}");
                        $this->assertLessThan(500, $code, "{$role} {$method} /{$r->uri()} crashed ({$code})");
                    } else {
                        $this->assertSame(403, $code, "{$role} must be refused {$method} /{$r->uri()}");
                    }
                }
            }
        }
        $this->assertGreaterThan(150, $count);
    }

    public function test_a_switched_off_person_is_refused_everywhere(): void
    {
        $u = $this->staff();
        $u->update(['is_active' => false]);
        foreach ($this->routes() as $r) {
            if ($this->permissionOf($r) && in_array('GET', $r->methods(), true) && ! str_contains($r->uri(), '{')) {
                $this->assertSame(403, $this->actingAs($u->fresh())->get($this->fill($r->uri()))->getStatusCode(), "/{$r->uri()}");
            }
        }
    }
}
