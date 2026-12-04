<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        RateLimiter::clear('login');
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/settings')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Mobile or email');
    }

    public function test_a_user_can_log_in_with_a_mobile_number_and_is_audited(): void
    {
        $u = $this->staff(['login' => '01712345678', 'password' => 'correct-horse-9']);
        $this->post('/login', ['login' => '01712345678', 'password' => 'correct-horse-9'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($u);
        $this->assertNotNull($u->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $u->id]);
        $this->get('/dashboard')->assertOk()->assertSee('Welcome');
    }

    public function test_a_new_login_goes_back_to_the_asked_page_but_always_starts_from_today(): void
    {
        $this->staff(['login' => '01712345678', 'password' => 'correct-horse-9']);
        $this->get('/calendar?date=2026-12-30')->assertRedirect('/login');
        $this->post('/login', ['login' => '01712345678', 'password' => 'correct-horse-9'])->assertRedirect('/calendar');
        auth()->logout();
        $this->flushSession();

        $this->get('/bookings?q=017&from=2026-12-01')->assertRedirect('/login');
        $this->post('/login', ['login' => '01712345678', 'password' => 'correct-horse-9'])->assertRedirect('/bookings?from=2026-12-01&q=017');
        auth()->logout();
        $this->flushSession();

        $this->post('/login', ['login' => '01712345678', 'password' => 'correct-horse-9'])->assertRedirect('/dashboard');
    }

    public function test_a_login_never_sends_the_user_to_another_site(): void
    {
        $this->staff(['login' => '01712345678', 'password' => 'correct-horse-9']);
        $this->withSession(['url.intended' => 'https://evil.example/steal?date=1'])
            ->post('/login', ['login' => '01712345678', 'password' => 'correct-horse-9'])->assertRedirect('/dashboard');
    }

    public function test_the_owner_from_the_seeder_can_log_in(): void
    {
        $this->post('/login', ['login' => '01700000000', 'password' => 'owner-test-password'])->assertRedirect('/dashboard');
        $this->assertSame('owner', auth()->user()->role);
    }

    public function test_wrong_password_and_unknown_user_are_refused_with_the_same_message(): void
    {
        $this->staff(['login' => '01712345678', 'password' => 'correct-horse-9']);
        $a = $this->from('/login')->post('/login', ['login' => '01712345678', 'password' => 'nope-nope-1']);
        $a->assertRedirect('/login')->assertSessionHasErrors(['login' => 'Wrong login or password.']);
        $b = $this->from('/login')->post('/login', ['login' => '01799999999', 'password' => 'nope-nope-1']);
        $b->assertSessionHasErrors(['login' => 'Wrong login or password.']);
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_failed']);
        $this->assertStringNotContainsString('nope-nope-1', json_encode(DB::table('audit_logs')->get()));
    }

    public function test_an_inactive_user_cannot_log_in(): void
    {
        $this->staff(['login' => '01712345678', 'password' => 'correct-horse-9', 'is_active' => false]);
        $this->post('/login', ['login' => '01712345678', 'password' => 'correct-horse-9'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_an_account_switched_off_while_logged_in_loses_access(): void
    {
        $u = $this->staff();
        $this->actingAs($u)->get('/dashboard')->assertOk();
        $u->update(['is_active' => false]);
        $this->actingAs($u->fresh())->get('/prices')->assertForbidden();
    }

    public function test_after_five_tries_in_a_minute_the_sixth_is_blocked_even_with_the_right_password(): void
    {
        $this->staff(['login' => '01712345678', 'password' => 'correct-horse-9']);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => '01712345678', 'password' => 'wrong-pass-'.$i])->assertSessionHasErrors('login');
        }
        $this->post('/login', ['login' => '01712345678', 'password' => 'correct-horse-9'])->assertStatus(429);
        $this->assertGuest();
        // another login name from the same address is counted separately
        $this->post('/login', ['login' => '01700000000', 'password' => 'owner-test-password'])->assertRedirect('/dashboard');
    }

    public function test_the_session_id_changes_on_login_and_logout_ends_the_session(): void
    {
        $this->staff(['login' => '01712345678', 'password' => 'correct-horse-9']);
        $this->get('/login');
        $before = session()->getId();
        $this->post('/login', ['login' => '01712345678', 'password' => 'correct-horse-9']);
        $this->assertNotSame($before, session()->getId());
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_forms_are_protected_by_the_csrf_middleware_and_every_form_carries_a_token(): void
    {
        $web = app(Kernel::class)->getMiddlewareGroups()['web'];
        $this->assertContains(PreventRequestForgery::class, $web, 'CSRF middleware is in the web group');
        $this->assertMatchesRegularExpression('/<input type="hidden" name="_token" value="[^"]{20,}"/', $this->get('/login')->getContent());
    }

    public function test_pages_send_security_headers(): void
    {
        $r = $this->get('/login');
        $r->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('frame-src https://www.youtube-nocookie.com', $r->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("img-src 'self' data: blob: https:", $r->headers->get('Content-Security-Policy'), 'a picture the person just chose can be previewed (blob:), nothing else new');
        $this->assertStringNotContainsString('blob:', str_replace("img-src 'self' data: blob: https:", '', (string) $r->headers->get('Content-Security-Policy')), 'blob: is allowed for pictures only');
    }

    public function test_passwords_and_the_pin_hash_are_never_shown_when_a_user_is_turned_into_json(): void
    {
        $arr = User::query()->first()->toArray();
        $this->assertArrayNotHasKey('password', $arr);
        $this->assertArrayNotHasKey('pin_hash', $arr);
    }
}
