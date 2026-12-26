<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Booking\HoldService;
use App\Services\Booking\Money;
use App\Services\Booking\SlotService;
use App\Services\Online\FakeGateway;
use App\Services\Online\OnlineBookingService;
use App\Services\Online\PaymentGateway;
use App\Services\Online\SslCommerzGateway;
use App\Services\Settings;
use App\Services\Sms\LogSmsGateway;
use App\Support\OpenPayments;
use App\Support\Preflight;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class OnlineBookingTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        config(['payment.driver' => 'fake']);
        app(Settings::class)->set('online_booking_enabled', true, $this->owner());
        $this->nowIs('2026-12-02 10:00:00');
        LogSmsGateway::$sent = [];
    }

    private function start(array $o = [], string $ip = '203.0.113.5'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/book', array_merge([
            'date' => '2026-12-05', 'slot' => 14, 'name' => 'Rahim Uddin', 'mobile' => '01711111111', 'amount' => 500, 'website' => '',
        ], $o));
    }

    /** Starts a payment and returns its checkout row. */
    private function checkout(array $o = [], string $ip = '203.0.113.5'): object
    {
        $this->start($o, $ip)->assertRedirect();

        return DB::table('online_checkouts')->orderByDesc('id')->first();
    }

    /** Press a button on the fake gateway page and follow the customer back to our callback, like a browser would. */
    private function press(object $c, string $outcome): TestResponse
    {
        $r = $this->post(route('pay.fake.press', [$c->token, $outcome]));
        $this->get($r->headers->get('Location'));

        return $r;
    }

    private function code(callable $f): ?string
    {
        try {
            $f();
        } catch (BookingException $e) {
            return $e->errorCode;
        }

        return null;
    }

    // ---------------- before Pay: nothing is held ----------------

    public function test_online_booking_is_closed_until_the_owner_switches_it_on_and_a_gateway_is_set(): void
    {
        app(Settings::class)->set('online_booking_enabled', false, $this->owner());
        $this->get('/book/2026-12-05/14')->assertOk()->assertSee('Online booking is paused')->assertSee('temporarily off');
        $this->start()->assertSessionHasErrors('online');
        app(Settings::class)->set('online_booking_enabled', true, $this->owner());
        config(['payment.driver' => 'none']);
        $this->get('/book/2026-12-05/14')->assertSee('Online booking is paused');
        $this->assertSame(0, DB::table('online_checkouts')->count());
    }

    /** R79: while online booking is off (an attack on the payment gateway, say) a free slot is still pressable and opens a card with the Owner's own words. */
    public function test_when_online_booking_is_off_a_pressed_slot_opens_the_card_with_the_owners_text(): void
    {
        $s = app(Settings::class);
        $s->set('contact_phone', '01407505404', $this->owner());
        $s->set('online_booking_enabled', false, $this->owner());
        // the standard text names the turf's phone number
        $page = $this->get('/?date=2026-12-05')->assertOk();
        $this->assertStringContainsString('href="'.url('/book/2026-12-05/14').'"', $page->getContent(), 'a free slot can still be pressed');
        $this->get('/book/2026-12-05/14')->assertOk()->assertSee('Online booking is paused')->assertSee('Please call 01407505404 and book your slot.')->assertSee('tel:01407505404', false)->assertSee('Saturday, 5 December 2026')->assertSee('7:30 pm');
        // the Owner's own words, changed at any time in Settings, line breaks kept, nothing run as code
        $text = "Due to a cyber security issue with online payments, online booking is temporarily off.\nPlease call 01407505404 and book your slot. <script>alert(1)</script>";
        $this->actingAs($this->owner())->post('/settings/general', ['staff_advance_days' => 60, 'public_slots_days' => 60, 'hold_minutes' => 5, 'online_min_advance' => 500, 'online_hold_minutes' => 5, 'online_closed_message' => $text, 'contact_phone' => '01407505404'])->assertSessionHas('status');
        auth()->logout();
        $html = $this->get('/book/2026-12-05/14')->assertOk()->assertSee('cyber security issue with online payments')->assertSee('Please call 01407505404 and book your slot.')->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('<br />', $html);
        $this->actingAs($this->owner())->post('/settings/general', ['staff_advance_days' => 60, 'public_slots_days' => 60, 'hold_minutes' => 5, 'online_min_advance' => 500, 'online_hold_minutes' => 5, 'online_closed_message' => 'Back on Monday.'])->assertSessionHas('status');
        auth()->logout();
        $this->get('/book/2026-12-05/14')->assertSee('Back on Monday.')->assertDontSee('cyber security');
        // too long a text is refused; an empty one goes back to the standard words
        $this->actingAs($this->owner())->post('/settings/general', ['staff_advance_days' => 60, 'public_slots_days' => 60, 'hold_minutes' => 5, 'online_min_advance' => 500, 'online_hold_minutes' => 5, 'online_closed_message' => str_repeat('x', 401)])->assertSessionHasErrors('online_closed_message');
        $this->actingAs($this->owner())->post('/settings/general', ['staff_advance_days' => 60, 'public_slots_days' => 60, 'hold_minutes' => 5, 'online_min_advance' => 500, 'online_hold_minutes' => 5, 'online_closed_message' => ''])->assertSessionHas('status');
        auth()->logout();
        $this->get('/book/2026-12-05/14')->assertSee('temporarily off');
        // nobody can book while it is off, whatever the form says
        $this->start()->assertSessionHasErrors('online');
        $this->assertSame(0, DB::table('online_checkouts')->count());
        // the Owner's settings page shows the box; Staff cannot reach it
        $this->actingAs($this->owner())->get('/settings')->assertOk()->assertSee('Message customers read when online booking is off');
        $this->actingAs($this->staff())->post('/settings/general', ['online_closed_message' => 'x'])->assertForbidden();
    }

    public function test_looking_at_a_slot_and_filling_the_form_holds_nothing(): void
    {
        $this->get('/book/2026-12-05/14')->assertOk()->assertSee('not held while you fill')->assertSee('Pay securely')->assertSee('2,600');
        $this->assertSame(0, DB::table('slot_holds')->count());
        $this->assertSame(0, DB::table('slot_occupancies')->count());
        $this->get('/')->assertOk()->assertSee('/book/2026-12-02/', false);   // available slots link to the form
        $this->assertSame('Available', $this->getJson('/api/public/slots?date=2026-12-05')->json('13.status'));
    }

    public function test_the_form_refuses_taken_past_and_far_slots(): void
    {
        $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $this->get('/book/2026-12-05/14')->assertRedirect('/');
        $this->get('/book/2026-12-01/14')->assertRedirect('/');
        $this->get('/book/2027-06-01/14')->assertRedirect('/');
        $this->get('/book/2026-12-05/17')->assertRedirect('/');
    }

    // ---------------- Pay: the hold ----------------

    public function test_pressing_pay_holds_the_slot_for_five_minutes_and_sends_the_customer_to_the_gateway(): void
    {
        $r = $this->start();
        $c = DB::table('online_checkouts')->first();
        $r->assertRedirect(route('pay.fake', $c->token));
        $this->assertSame(['pending', 500, 2600, 'fake', '2026-12-02 10:05:00'], [$c->status, $c->amount, $c->total, $c->gateway, $c->expires_at]);
        $hold = DB::table('slot_holds')->first();
        $this->assertNull($hold->user_id);
        $this->assertSame('hold', DB::table('slot_occupancies')->value('kind'));
        $this->assertSame('In progress', $this->getJson('/api/public/slots?date=2026-12-05')->json('13.status'), 'the public sees it as being paid for (R77), not as booked');
        $this->assertSame('hold', collect(app(SlotService::class)->forDate('2026-12-05'))->firstWhere('slot_no', 14)['status']);
        $this->get(route('pay.fake', $c->token))->assertOk()->assertSee('FAKE payment gateway');
        // nobody else can take it, staff included
        $this->assertSame('SLOT_TAKEN', $this->code(fn () => app(HoldService::class)->create($this->staff(), '2026-12-05', 14)));
        $this->assertSame('SLOT_HELD', $this->code(fn () => app(OnlineBookingService::class)->start(['date' => '2026-12-05', 'slot' => 14, 'name' => 'Other', 'mobile' => '01822222222', 'amount' => 500], '198.51.100.9')), 'somebody else is paying for it');
    }

    public function test_the_amount_must_be_between_the_minimum_advance_and_the_price(): void
    {
        $o = app(OnlineBookingService::class);
        $in = ['date' => '2026-12-05', 'slot' => 14, 'name' => 'Rahim', 'mobile' => '01711111111'];
        foreach (['0', '499', '2601', '12.5', 'abc', '-5', ''] as $bad) {
            $this->assertSame('INVALID', $this->code(fn () => $o->start($in + ['amount' => $bad], '203.0.113.5')), "amount {$bad}");
        }
        $this->assertSame(0, DB::table('online_checkouts')->count());
        $this->assertSame(0, DB::table('slot_holds')->count());
        $this->assertNull($this->code(fn () => $o->start($in + ['amount' => '2600'], '203.0.113.5')), 'the full price is allowed');
        // the minimum can never be more than the price itself
        app(Settings::class)->set('online_min_advance', 9999, $this->owner());
        $q = $o->quote('2026-12-06', 3);
        $this->assertSame([1800, 1800], [$q['price'], $q['min']]);
    }

    public function test_bad_names_and_mobiles_are_refused_and_a_robot_is_ignored(): void
    {
        $o = app(OnlineBookingService::class);
        foreach ([['name' => '  '], ['name' => str_repeat('a', 101)], ['mobile' => '12345'], ['mobile' => '01211111111']] as $bad) {
            $this->assertSame('INVALID', $this->code(fn () => $o->start($bad + ['date' => '2026-12-05', 'slot' => 14, 'name' => 'Rahim', 'mobile' => '01711111111', 'amount' => 500], '203.0.113.5')));
        }
        $this->start(['website' => 'http://spam'])->assertRedirect('/');
        $this->assertSame(0, DB::table('online_checkouts')->count(), 'the hidden field filled = a robot');
    }

    public function test_up_to_three_open_payments_per_customer_and_a_count_per_hour(): void
    {
        $svc = fn (int $slot, string $mobile = '01711111111', string $ip = '203.0.113.5') => $this->code(fn () => app(OnlineBookingService::class)->start(['date' => '2026-12-05', 'slot' => $slot, 'name' => 'X', 'mobile' => $mobile, 'amount' => 500], $ip));
        $a = $this->checkout();                       // slot 14
        $this->assertNull($svc(15), 'a second window is fine (R77)');
        $this->assertNull($svc(16), 'and a third');
        $this->assertSame('PAYMENT_OPEN', $svc(12), 'a 4th open one is refused (same mobile)');
        $this->assertSame(3, DB::table('online_checkouts')->where('status', 'pending')->count());
        $this->press($a, 'cancel');
        $this->assertNull($svc(12), 'a window is free again after a cancel');
        // an address shared by many people (a phone network) allows more than one customer
        $this->assertNull($svc(11, '01833333333', '203.0.113.5'), 'another customer from the same address');
    }

    public function test_the_hourly_count_stops_a_robot_but_not_a_customer_who_changes_his_mind(): void
    {
        $svc = fn (int $slot) => $this->code(fn () => app(OnlineBookingService::class)->start(['date' => '2026-12-05', 'slot' => $slot, 'name' => 'X', 'mobile' => '01711111111', 'amount' => 500], '203.0.113.5'));
        foreach ([14, 15, 16, 13, 12, 11] as $slot) {
            $this->assertNull($svc($slot), "start #$slot");
            $this->press(DB::table('online_checkouts')->orderByDesc('id')->first(), 'cancel');
        }
        $this->assertSame('TOO_MANY', $svc(10), 'the 7th start within the hour');
        Carbon::setTestNow(now()->addMinutes(61));
        $this->assertNull($svc(10), 'fine again an hour later');
    }

    /** The cookie the browser keeps (what the server set on the first Pay), to send with later requests. */
    private function withOwn(array $tokens): static
    {
        return $this->withCookie(OpenPayments::COOKIE, json_encode($tokens));
    }

    /** A different browser: no cookie (the test case keeps default cookies between requests, a real stranger would not have ours). */
    private function stranger(): static
    {
        $this->defaultCookies = [];

        return $this;
    }

    public function test_pressing_pay_gives_the_browser_a_cookie_with_its_open_payment(): void
    {
        $r = $this->start();
        $c = DB::table('online_checkouts')->first();
        $r->assertCookie(OpenPayments::COOKIE);
        $this->assertNotEmpty($c->redirect_url, 'the payment page address is kept, so Continue can go back to it');
    }

    public function test_back_from_the_payment_page_the_customer_sees_his_own_open_payment_and_can_continue_or_cancel(): void
    {
        $c = $this->checkout();
        // the same browser: the slot page says so at the top, marks the slot as "yours" and keeps it linked
        $page = $this->withOwn([$c->token])->get('/?date=2026-12-05')->assertOk();
        $page->assertSee('Your slot in progress')->assertSee('Continue payment')->assertSee('Cancel')->assertSee('yours-tag', false)->assertSee(route('pay.continue', $c->token), false);
        $page->assertSee('My slots');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->assertStringContainsString('class="pill inprogress"', $page->getContent(), 'the legend has the new colour');
        // a stranger sees only "In progress": no banner, no token, no name, no amount
        $other = $this->stranger()->get('/?date=2026-12-05')->assertOk();
        $other->assertDontSee('Your slot in progress')->assertDontSee('yours-tag', false)->assertDontSee($c->token)->assertDontSee('Rahim Uddin')->assertDontSee('My slots');
        $this->assertStringContainsString('In progress', $other->getContent());
        // pressing the slot (Back, then tap) shows the open payment instead of "taken"
        $this->withOwn([$c->token])->get('/book/2026-12-05/14')->assertOk()->assertSee('Your payment is')->assertSee('Continue payment')->assertSee('Cancel this payment');
        // Continue goes back to the very same payment page
        $this->get(route('pay.continue', $c->token))->assertRedirect(route('pay.fake', $c->token));
        // a stranger pressing the same slot is told somebody is paying
        $this->stranger()->get('/book/2026-12-05/14')->assertRedirect('/')->assertSessionHas('public_notice', fn ($m) => str_contains($m, 'Someone is paying for this slot right now'));
    }

    public function test_my_slots_lists_what_this_browser_has_open_and_nothing_else(): void
    {
        $a = $this->checkout();
        $b = $this->checkout(['slot' => 15, 'name' => 'Other Name'], '203.0.113.5');
        $this->stranger()->get('/my-slots')->assertOk()->assertSee('You have no payment open right now')->assertDontSee($a->token);
        $r = $this->withOwn([$a->token, $b->token])->get('/my-slots')->assertOk()->assertSee('Your slots in progress')->assertSee(route('pay.continue', $a->token), false)->assertSee(route('pay.continue', $b->token), false)->assertSee('MY SLOTS');
        $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
        $this->assertStringContainsString('noindex', (string) $r->headers->get('X-Robots-Tag'));
        // somebody else's token in my cookie shows nothing for it once it is not open
        $this->press($a, 'cancel');
        $this->withOwn([$a->token, $b->token])->get('/my-slots')->assertDontSee(route('pay.continue', $a->token), false)->assertSee(route('pay.continue', $b->token), false);
        // a made-up cookie is ignored
        $this->withOwn(['nope', str_repeat('x', 40)])->get('/my-slots')->assertOk()->assertSee('You have no payment open right now');
    }

    public function test_pressing_pay_again_for_the_same_slot_goes_back_to_the_same_payment(): void
    {
        $c = $this->checkout();
        $this->assertSame(1, DB::table('slot_holds')->count());
        // the same browser (its cookie), even with another mobile typed
        $r = $this->withOwn([$c->token])->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])->post('/book', ['date' => '2026-12-05', 'slot' => 14, 'name' => 'Rahim', 'mobile' => '01955555555', 'amount' => 500, 'website' => '']);
        $r->assertRedirect(route('pay.fake', $c->token));
        // no cookie, but the same mobile from the same address
        $this->stranger()->start()->assertRedirect(route('pay.fake', $c->token));
        $this->assertSame(1, DB::table('online_checkouts')->count(), 'no second payment');
        $this->assertSame(1, DB::table('slot_holds')->count(), 'no second hold');
        // another person is refused
        $this->stranger()->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->post('/book', ['date' => '2026-12-05', 'slot' => 14, 'name' => 'Other', 'mobile' => '01822222222', 'amount' => 500, 'website' => ''])->assertSessionHasErrors('online');
        $this->assertSame(1, DB::table('slot_holds')->count());
    }

    public function test_cancel_lets_the_slot_go_at_once_and_it_can_be_taken_by_anybody(): void
    {
        $c = $this->checkout();
        $this->withOwn([$c->token])->post(route('pay.release', $c->token))->assertRedirect('/')->assertSessionHas('public_notice', fn ($m) => str_contains($m, 'Cancelled'));
        $this->assertSame('cancelled', DB::table('online_checkouts')->where('id', $c->id)->value('status'));
        $this->assertSame(0, DB::table('slot_holds')->count());
        $this->assertSame('Available', $this->getJson('/api/public/slots?date=2026-12-05')->json('13.status'));
        // somebody else can book it now
        $this->assertNull($this->code(fn () => app(OnlineBookingService::class)->start(['date' => '2026-12-05', 'slot' => 14, 'name' => 'Other', 'mobile' => '01822222222', 'amount' => 500], '198.51.100.9')));
        // Continue on a payment that is not open any more goes home with a note
        $this->get(route('pay.continue', $c->token))->assertRedirect('/')->assertSessionHas('public_notice');
        // a paid booking is never touched by a Cancel press
        $p = $this->checkout(['slot' => 3, 'mobile' => '01933333333'], '198.51.100.20');
        FakeGateway::press($p->tran_id, 'success');
        $this->get(route('pay.success', $p->token));
        $this->assertSame('paid', DB::table('online_checkouts')->where('id', $p->id)->value('status'));
        $this->post(route('pay.release', $p->token));
        $this->assertSame('paid', DB::table('online_checkouts')->where('id', $p->id)->value('status'));
        $this->assertSame(1, DB::table('bookings')->where('slot_no', 3)->count());
    }

    public function test_a_payment_that_ran_out_of_time_is_not_open_and_shows_nowhere(): void
    {
        $c = $this->checkout();
        Carbon::setTestNow(now()->addMinutes(6));
        $this->withOwn([$c->token])->get('/?date=2026-12-05')->assertOk()->assertDontSee('Your slot in progress')->assertDontSee('My slots');
        $this->get(route('pay.continue', $c->token))->assertRedirect('/');
        $this->assertSame('Available', $this->getJson('/api/public/slots?date=2026-12-05')->json('13.status'), 'the slot is free again');
    }

    public function test_the_public_page_data_still_holds_no_customer_details_with_open_payments(): void
    {
        $c = $this->checkout(['name' => 'Rahim Uddin']);
        $json = $this->getJson('/api/public/slots?date=2026-12-05')->getContent();
        foreach (['Rahim', '01711111111', $c->token, 'KT'] as $needle) {
            $this->assertStringNotContainsString($needle, $json, "the public slot list never carries $needle");
        }
    }

    public function test_a_gateway_that_cannot_open_leaves_no_hold_behind(): void
    {
        $this->app->bind(PaymentGateway::class, fn () => new class extends FakeGateway
        {
            public function init(array $p): array
            {
                throw new \RuntimeException('gateway down');
            }
        });
        $this->start()->assertSessionHasErrors('online');
        $this->assertSame(0, DB::table('slot_holds')->count());
        $this->assertSame(0, DB::table('slot_occupancies')->count());
        $this->assertSame('failed', DB::table('online_checkouts')->value('status'));
        $this->assertSame('Available', $this->getJson('/api/public/slots?date=2026-12-05')->json('13.status'));
    }

    // ---------------- the gateway comes back ----------------

    public function test_a_successful_payment_makes_the_booking_the_ticket_and_one_sms(): void
    {
        $c = $this->checkout();
        $this->press($c, 'success')->assertRedirect(route('pay.success', $c->token));
        $this->get(route('pay.success', $c->token))->assertRedirect(route('pay.result', $c->token));
        $res = $this->get(route('pay.result', $c->token));
        $paid = DB::table('online_checkouts')->first();
        $res->assertRedirect(route('ticket', $paid->ticket_token));
        $this->assertSame('paid', $paid->status);

        $b = DB::table('bookings')->first();
        $system = User::where('is_system', true)->first();
        $this->assertSame(['online', 'KT-26120514', 'Rahim Uddin', '01711111111', 2600, 500, 'confirmed', $system->id], [$b->source, $b->code, $b->customer_name_snapshot, $b->customer_mobile_snapshot, $b->total, $b->paid_total, $b->status, $b->created_by]);
        $p = DB::table('booking_payments')->first();
        $this->assertSame(['online', 'advance', 500, $system->id], [$p->method, $p->kind, $p->amount, $p->received_by]);
        $this->assertStringStartsWith('FAKEBANK', $p->reference);
        $this->assertSame(['booking', $b->id], [DB::table('slot_occupancies')->value('kind'), DB::table('slot_occupancies')->value('booking_id')]);
        $this->assertSame(0, DB::table('slot_holds')->count());
        $this->assertSame(0, DB::table('watch_credentials')->count(), 'an advance is not a full payment');
        $this->assertCount(1, LogSmsGateway::$sent);
        $this->assertStringContainsString($b->code, LogSmsGateway::$sent[0]['text']);
        $this->assertStringContainsString('01711111111', LogSmsGateway::$sent[0]['to']);

        // the staff window and the register show name, mobile and Online
        $this->actingAs($this->staff())->get('/calendar?date=2026-12-05')->assertOk()->assertSee('Rahim Uddin')->assertSee('01711111111')->assertSee('Online');
        $this->actingAs($this->staff())->get('/bookings/'.$b->code)->assertOk()->assertSee('FAKEBANK');
        $this->assertSame('Booked', $this->getJson('/api/public/slots?date=2026-12-05')->json('13.status'));
    }

    public function test_paying_the_full_price_online_sends_the_watch_login_in_the_one_sms(): void
    {
        $c = $this->checkout(['amount' => 2600]);
        $this->press($c, 'success');
        $this->get(route('pay.success', $c->token));
        $this->assertSame(1, DB::table('watch_credentials')->count());
        $this->assertCount(1, LogSmsGateway::$sent);
        $this->assertStringContainsString('fully paid', LogSmsGateway::$sent[0]['text']);
        $this->assertStringContainsString(DB::table('watch_credentials')->value('watch_id'), LogSmsGateway::$sent[0]['text']);
        $this->assertSame(1, DB::table('sms_outbox')->count());
    }

    public function test_the_ticket_is_a_secret_link_with_a_qr_and_the_public_qr_page_stays_limited(): void
    {
        $c = $this->checkout();
        $this->press($c, 'success');
        $this->get(route('pay.success', $c->token));
        $c = DB::table('online_checkouts')->first();
        $b = DB::table('bookings')->first();
        $page = $this->get(route('ticket', $c->ticket_token))->assertOk()->assertSee('Save as picture')->assertSee('Print');
        $this->assertStringContainsString('noindex', (string) $this->get(route('ticket.image', $c->ticket_token))->headers->get('X-Robots-Tag'));
        $svg = $this->get(route('ticket.image', $c->ticket_token))->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->getContent();
        foreach (['Rahim Uddin', '01711111111', $b->code, 'Tk 2,600', 'Tk 500', 'Tk 2,100', 'BALANCE DUE', '7:30 pm', 'data:image/svg+xml;base64,'] as $must) {
            $this->assertStringContainsString($must, $svg, $must);
        }
        // the QR leads to the limited public page (no name, mobile or amounts)
        $this->get('/v/'.$b->verify_token)->assertOk()->assertDontSee('Rahim')->assertDontSee('01711111111')->assertSee($b->code);
        // only the long secret works; the QR token, the result token and guesses do not
        foreach ([$b->verify_token, $c->token, str_repeat('a', 40), 'short'] as $nope) {
            $this->get(route('ticket', $nope))->assertNotFound();
            $this->get(route('ticket.image', $nope))->assertNotFound();
        }
        $this->assertNotSame($c->ticket_token, $c->token);
        $this->assertNotSame($c->ticket_token, $b->verify_token);
        $this->assertNotNull($page);
    }

    public function test_the_callback_alone_proves_nothing_the_server_asks_the_gateway(): void
    {
        $c = $this->checkout();
        $this->get(route('pay.success', $c->token))->assertRedirect(route('pay.result', $c->token));   // "success" page opened, but the gateway never confirmed
        $this->assertSame('pending', DB::table('online_checkouts')->value('status'));
        $this->assertSame(0, DB::table('bookings')->count());
        $this->get(route('pay.result', $c->token))->assertOk()->assertSee('Checking your');
        $this->post(route('pay.ipn'), ['tran_id' => $c->tran_id, 'status' => 'VALID', 'val_id' => 'forged'])->assertOk();
        $this->assertSame(0, DB::table('bookings')->count(), 'a forged IPN does nothing');
        $this->post(route('pay.ipn'), ['tran_id' => 'nope', 'status' => 'VALID'])->assertOk();
    }

    public function test_the_return_page_the_ipn_and_a_refresh_make_exactly_one_booking(): void
    {
        $c = $this->checkout();
        FakeGateway::press($c->tran_id, 'success');
        $this->post(route('pay.ipn'), ['tran_id' => $c->tran_id, 'status' => 'VALID', 'val_id' => 'v'])->assertOk();
        $this->get(route('pay.success', $c->token));
        $this->post(route('pay.success', $c->token));
        $this->post(route('pay.ipn'), ['tran_id' => $c->tran_id, 'status' => 'VALID']);
        $this->assertSame([1, 1, 1], [DB::table('bookings')->count(), DB::table('booking_payments')->count(), DB::table('sms_outbox')->count()]);
        $this->assertSame(500, (int) DB::table('bookings')->value('paid_total'));
    }

    public function test_fail_and_cancel_free_the_slot_and_never_touch_a_paid_booking(): void
    {
        $c = $this->checkout();
        $this->press($c, 'fail');
        $this->get(route('pay.fail', $c->token));
        $this->assertSame(['failed', 0, 0], [DB::table('online_checkouts')->value('status'), DB::table('slot_holds')->count(), DB::table('slot_occupancies')->count()]);
        $this->get(route('pay.result', $c->token))->assertOk()->assertSee('not done');
        $this->assertSame('Available', $this->getJson('/api/public/slots?date=2026-12-05')->json('13.status'));

        $c2 = $this->checkout(['slot' => 15, 'mobile' => '01822222222'], '198.51.100.7');
        $this->press($c2, 'success');
        $this->get(route('pay.success', $c2->token));
        $this->get(route('pay.cancel', $c2->token));   // a late "cancel" after the money was confirmed
        $this->assertSame('paid', DB::table('online_checkouts')->where('id', $c2->id)->value('status'));
        $this->assertSame(1, DB::table('bookings')->count());
    }

    public function test_the_amount_the_gateway_took_must_match_or_it_is_all_paid_back(): void
    {
        $c = $this->checkout();
        $this->press($c, 'wrong_amount');
        $this->get(route('pay.success', $c->token));
        $this->assertSame(0, DB::table('bookings')->count());
        $this->assertSame('refund_due', DB::table('online_checkouts')->value('status'));
        $d = DB::table('online_refund_dues')->first();
        $this->assertSame([501, 'amount_mismatch', 'pending'], [$d->amount, $d->reason, $d->status]);
        $this->assertSame(0, DB::table('slot_occupancies')->count(), 'the slot is let go');
    }

    // ---------------- paying late ----------------

    public function test_a_payment_that_arrives_after_the_hold_ran_out_still_books_when_the_slot_is_free(): void
    {
        $c = $this->checkout();
        Carbon::setTestNow('2026-12-02 10:07:00');
        app(HoldService::class)->cleanupExpired();
        app(OnlineBookingService::class)->expirePending();
        $this->assertSame('expired', DB::table('online_checkouts')->value('status'));
        $this->assertSame(0, DB::table('slot_occupancies')->count());
        $this->press($c, 'success');
        $this->get(route('pay.success', $c->token));
        $this->assertSame('paid', DB::table('online_checkouts')->value('status'));
        $this->assertSame(1, DB::table('bookings')->count());
        $this->assertSame('booking', DB::table('slot_occupancies')->value('kind'));
    }

    public function test_a_payment_after_somebody_else_took_the_slot_becomes_a_refund_due_never_a_double_booking(): void
    {
        $c = $this->checkout(['amount' => 1000]);
        Carbon::setTestNow('2026-12-02 10:07:00');
        app(HoldService::class)->cleanupExpired();
        app(OnlineBookingService::class)->expirePending();
        $staffBooking = $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $this->press($c, 'success');
        $this->get(route('pay.success', $c->token));
        $this->assertSame(1, DB::table('bookings')->count());
        $this->assertSame($staffBooking->id, (int) DB::table('slot_occupancies')->value('booking_id'));
        $d = DB::table('online_refund_dues')->first();
        $this->assertSame([1000, 'late_slot_lost', 'pending', '01711111111'], [$d->amount, $d->reason, $d->status, $d->customer_mobile]);
        $this->get(route('pay.result', $c->token))->assertOk()->assertSee('paid back by the turf');
        $this->assertDatabaseHas('audit_logs', ['action' => 'online.refund_due']);

        // Staff see it, only the Owner can mark it paid back, with the gateway panel reference
        $this->actingAs($this->staff())->get('/online')->assertOk()->assertSee('Paid, but the slot was gone');
        $this->actingAs($this->staff())->post("/online/payback/{$d->id}", ['reference' => 'R1'])->assertForbidden();
        $this->actingAs($this->owner())->post("/online/payback/{$d->id}", ['reference' => ''])->assertSessionHasErrors();
        $this->actingAs($this->owner())->post("/online/payback/{$d->id}", ['reference' => 'SSL-REF-77'])->assertSessionHas('status');
        $this->assertSame(['done', 'SSL-REF-77'], [DB::table('online_refund_dues')->value('status'), DB::table('online_refund_dues')->value('done_reference')]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'online.refund_done']);
    }

    public function test_voiding_an_online_booking_with_a_refund_is_paid_back_from_the_gateway_panel(): void
    {
        $c = $this->checkout();
        $this->press($c, 'success');
        $this->get(route('pay.success', $c->token));
        $b = DB::table('bookings')->first();
        $this->setPin();
        $staff = $this->staff();
        // a staff member cannot pick "online" as a method on a normal booking, and cannot choose a method on an online one
        $cash = $this->bookSlot($staff, '2026-12-06', 3, 500, ['mobile' => '01733333333']);
        $this->assertSame('INVALID', $this->code(fn () => app(BookingService::class)->void($staff, $cash->code, 'x', '482913', ['amount' => 100, 'method' => 'online', 'reference' => 'x', 'request_key' => (string) Str::uuid()])));
        app(BookingService::class)->void($staff, $b->code, 'Customer asked', '482913', ['amount' => 300, 'method' => 'cash', 'request_key' => (string) Str::uuid()]);
        $this->assertSame('online', DB::table('refunds')->where('source_id', $b->id)->value('method'), 'forced to the gateway');
        $d = DB::table('online_refund_dues')->first();
        $this->assertSame([300, 'void', $b->id], [$d->amount, $d->reason, $d->booking_id]);
        $this->assertStringStartsWith('FAKEBANK', $d->gateway_ref);
        $this->get(route('ticket', DB::table('online_checkouts')->value('ticket_token')).'/image.svg')->assertOk()->assertSee('VOIDED', false);
    }

    // ---------------- housekeeping, privacy, setup ----------------

    public function test_the_fake_gateway_cannot_be_used_on_the_live_site(): void
    {
        $c = $this->checkout();
        config(['app.env' => 'production', 'payment.allow_fake_in_production' => false]);
        $this->get(route('pay.fake', $c->token))->assertNotFound();
        $this->post(route('pay.fake.press', [$c->token, 'success']))->assertNotFound();
        $this->assertSame('fail', collect(app(Preflight::class)->checks())->firstWhere('label', 'Online payment')['level']);
        config(['payment.driver' => 'none']);
        $this->assertSame('warn', collect(app(Preflight::class)->checks())->firstWhere('label', 'Online payment')['level']);
    }

    public function test_the_owner_sets_the_minimum_and_the_switch_in_settings(): void
    {
        $o = $this->owner();
        $this->actingAs($o)->get('/settings')->assertOk()->assertSee('The least a customer pays online');
        $this->actingAs($o)->post('/settings/general', ['staff_advance_days' => 60, 'public_slots_days' => 60, 'hold_minutes' => 5, 'online_min_advance' => 800, 'online_hold_minutes' => 6, 'contact_phone' => '01700000000'])->assertSessionHas('status');
        $s = app(Settings::class);
        $this->assertSame([false, 800, 6], [$s->get('online_booking_enabled'), $s->get('online_min_advance'), $s->get('online_hold_minutes')], 'unticked = off');
        $this->actingAs($o)->post('/settings/general', ['staff_advance_days' => 60, 'hold_minutes' => 5, 'online_booking_enabled' => 1, 'online_min_advance' => 800, 'online_hold_minutes' => 20])->assertSessionHasErrors('online_hold_minutes');
    }

    public function test_the_system_user_cannot_log_in_and_is_not_in_the_staff_list(): void
    {
        $sys = User::where('is_system', true)->first();
        $this->assertFalse((bool) $sys->is_active);
        $this->post('/login', ['login' => $sys->login, 'password' => 'anything'])->assertSessionHasErrors();
        $this->flushSession();
        $this->actingAs($this->owner())->get('/staff')->assertOk()->assertDontSee('online@system.invalid');
    }

    public function test_public_pages_never_show_customer_details_before_the_ticket(): void
    {
        $c = $this->checkout();
        $html = $this->get('/')->getContent().$this->get(route('pay.result', $c->token))->getContent().json_encode($this->getJson('/api/public/slots?date=2026-12-05')->json());
        foreach (['Rahim', '01711111111', $c->tran_id, 'KT-'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    // ---------------- the real gateway: request shapes (no sandbox yet) ----------------

    public function test_sslcommerz_requests_and_answers_are_checked(): void
    {
        config(['payment.driver' => 'sslcommerz', 'payment.sslcommerz.store_id' => 'teststore', 'payment.sslcommerz.store_password' => 'secret', 'payment.sslcommerz.sandbox' => true]);
        Http::fake([
            'sandbox.sslcommerz.com/gwprocess/v4/api.php' => Http::response(['status' => 'SUCCESS', 'sessionkey' => 'SK1', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/abc']),
            'sandbox.sslcommerz.com/validator/api/validationserverAPI.php*' => Http::sequence()
                ->push(['status' => 'VALID', 'tran_id' => 'T1', 'amount' => '500.00', 'currency_type' => 'BDT', 'bank_tran_id' => 'BANK1', 'card_type' => 'BKASH-BKash'])
                ->push(['status' => 'VALID', 'tran_id' => 'OTHER', 'amount' => '500.00', 'currency_type' => 'BDT'])
                ->push(['status' => 'VALID', 'tran_id' => 'T1', 'amount' => '500.50', 'currency_type' => 'BDT'])
                ->push(['status' => 'FAILED', 'tran_id' => 'T1', 'amount' => '500.00', 'currency_type' => 'BDT'])
                ->push(['status' => 'VALID', 'tran_id' => 'T1', 'amount' => '500.00', 'currency_type' => 'USD']),
        ]);
        $g = new SslCommerzGateway;
        $this->assertTrue($g->configured());
        $r = $g->init(['tran_id' => 'T1', 'amount' => 500, 'name' => 'Rahim', 'mobile' => '01711111111', 'token' => 'TOK', 'success_url' => 'https://x.test/s', 'fail_url' => 'https://x.test/f', 'cancel_url' => 'https://x.test/c', 'ipn_url' => 'https://x.test/i']);
        $this->assertSame(['SK1', 'https://sandbox.sslcommerz.com/EasyCheckOut/abc'], [$r['session_key'], $r['redirect_url']]);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'gwprocess') && $req['store_id'] === 'teststore' && $req['total_amount'] === '500.00' && $req['currency'] === 'BDT' && $req['tran_id'] === 'T1' && $req['success_url'] === 'https://x.test/s' && $req['ipn_url'] === 'https://x.test/i' && $req['cus_phone'] === '01711111111');
        $v = $g->validate(['val_id' => 'V1'], 'T1');
        $this->assertSame([true, 500, 'BANK1'], [$v['valid'], $v['amount'], $v['bank_tran_id']]);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'validationserverAPI') && $req['val_id'] === 'V1' && $req['format'] === 'json');
        $this->assertFalse($g->validate(['val_id' => 'V1'], 'T1')['valid'], 'another transaction id');
        $this->assertFalse($g->validate(['val_id' => 'V1'], 'T1')['valid'], 'paisa in the amount');
        $this->assertFalse($g->validate(['val_id' => 'V1'], 'T1')['valid'], 'status not valid');
        $this->assertFalse($g->validate(['val_id' => 'V1'], 'T1')['valid'], 'wrong currency');
        $this->assertFalse($g->validate([], 'T1')['valid'], 'no val_id');
    }

    public function test_a_payment_page_on_a_strange_host_is_refused(): void
    {
        config(['payment.sslcommerz.store_id' => 's', 'payment.sslcommerz.store_password' => 'p']);
        Http::fake(['*' => Http::response(['status' => 'SUCCESS', 'sessionkey' => 'x', 'GatewayPageURL' => 'https://evil.example/pay'])]);
        $this->expectException(\RuntimeException::class);
        (new SslCommerzGateway)->init(['tran_id' => 'T', 'amount' => 5, 'name' => 'n', 'mobile' => '01711111111', 'token' => 't', 'success_url' => 'a', 'fail_url' => 'b', 'cancel_url' => 'c', 'ipn_url' => 'd']);
    }

    public function test_whole_taka_parsing_has_no_floats(): void
    {
        foreach (['500' => 500, '500.00' => 500, ' 1800.0 ' => 1800, '500.50' => null, '-5' => null, 'abc' => null, '' => null, '1e3' => null, '500.001' => null] as $in => $out) {
            $this->assertSame($out, Money::parseTaka((string) $in), "'{$in}'");
        }
    }

    public function test_the_expire_job_marks_unfinished_payments_and_frees_the_slot(): void
    {
        $c = $this->checkout();
        Carbon::setTestNow('2026-12-02 10:06:00');
        $this->assertSame(1, app(OnlineBookingService::class)->expirePending());
        $this->assertSame(['expired', 0], [DB::table('online_checkouts')->value('status'), DB::table('slot_holds')->count()]);
        $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->description)->implode('|');
        $this->assertStringContainsString('online-expire', $events);
        $this->assertNotNull($c);
    }

    // ---------------- the rest is paid at the turf; finding the booking by mobile ----------------

    private function onlineBooking(int $amount = 500, string $mobile = '01711111111', int $slot = 14, string $name = 'Rahim Uddin'): object
    {
        $c = $this->checkout(['amount' => $amount, 'mobile' => $mobile, 'slot' => $slot, 'name' => $name], '198.51.100.'.random_int(1, 200));
        $this->press($c, 'success');

        return DB::table('bookings')->orderByDesc('id')->first();
    }

    public function test_staff_complete_an_online_booking_at_the_turf_and_the_second_sms_and_watch_login_follow(): void
    {
        $b = $this->onlineBooking(500);
        $staff = $this->staff();
        $this->assertCount(1, LogSmsGateway::$sent);
        // the booking page offers the rest and entry waits for it
        $this->actingAs($staff)->get("/bookings/{$b->code}")->assertOk()->assertSee('Collect payment')->assertSee('2,100')->assertSee('Collect ৳2,100 first');
        $r = $this->actingAs($staff)->post("/bookings/{$b->code}/entry");
        $this->assertSame(0, DB::table('watch_credentials')->count());
        $this->assertNull(DB::table('bookings')->where('id', $b->id)->value('entry_authorized_at'), 'entry needs the full payment: '.$r->getStatusCode());
        $r = $this->actingAs($staff)->post("/bookings/{$b->code}/payments", ['request_key' => (string) Str::uuid(), 'amount' => '2100', 'method' => 'cash']);
        $this->assertSame(302, $r->getStatusCode(), (string) $r->getContent());
        $row = DB::table('bookings')->where('id', $b->id)->first();
        $this->assertSame([2600, 0], [$row->paid_total, $row->total - $row->paid_total]);
        $this->assertSame(['online', 'cash'], DB::table('booking_payments')->where('booking_id', $b->id)->orderBy('id')->pluck('method')->all());
        $this->assertSame(['advance', 'additional'], DB::table('booking_payments')->where('booking_id', $b->id)->orderBy('id')->pluck('kind')->all());
        $this->assertSame(1, DB::table('watch_credentials')->count(), 'fully paid: the watch login is issued');
        $this->assertCount(2, LogSmsGateway::$sent, 'exactly the second SMS, never a third');
        $this->actingAs($staff)->post("/bookings/{$b->code}/entry")->assertSessionHas('status');
        $this->assertNotNull(DB::table('bookings')->where('id', $b->id)->value('entry_authorized_at'));
        // the customer's own ticket now says fully paid
        $this->get(route('ticket.image', DB::table('online_checkouts')->value('ticket_token')))->assertSee('FULLY PAID', false);
        // paying more than the due is refused
        $this->actingAs($staff)->post("/bookings/{$b->code}/payments", ['request_key' => (string) Str::uuid(), 'amount' => '1', 'method' => 'cash'])->assertSessionHasErrors();
    }

    public function test_the_register_finds_a_booking_by_mobile_number_in_any_way_it_is_typed(): void
    {
        $this->onlineBooking(500, '01711111111', 14, 'Rahim Uddin');
        $this->bookSlot($this->staff(), '2026-12-06', 3, 500, ['mobile' => '01822222222', 'name' => 'Salma Begum']);
        $staff = $this->staff();
        foreach (['01711111111', '1711111111', '+8801711111111', '8801711111111', '017 1111 1111', '01711-111111', '111111', '1711'] as $typed) {
            $this->actingAs($staff)->get('/bookings?q='.urlencode($typed))->assertOk()->assertSee('Rahim Uddin')->assertDontSee('Salma Begum');
        }
        $this->actingAs($staff)->get('/bookings?q=01822222222')->assertSee('Salma Begum')->assertDontSee('Rahim Uddin');
        $this->actingAs($staff)->get('/bookings?q=salma')->assertSee('Salma Begum')->assertDontSee('Rahim Uddin');
        $code = DB::table('bookings')->where('customer_name_snapshot', 'Rahim Uddin')->value('code');
        $this->actingAs($staff)->get('/bookings?q='.strtolower($code))->assertSee('Rahim Uddin')->assertDontSee('Salma Begum');
        $this->actingAs($staff)->get('/bookings?q=99999999')->assertOk()->assertSee('No booking matches');
        $this->actingAs($staff)->get('/bookings?q=%25')->assertOk()->assertSee('No booking matches');   // a % is a letter, not "everything"
        $this->actingAs($staff)->get('/bookings')->assertOk()->assertSee('Rahim Uddin')->assertSee('Salma Begum');
    }

    public function test_the_register_shows_the_due_and_a_collect_button_and_filters_by_money_and_source(): void
    {
        $due = $this->onlineBooking(500, '01711111111', 14, 'Rahim Uddin');
        $paid = $this->bookSlot($this->staff(), '2026-12-06', 3, 1800, ['mobile' => '01822222222', 'name' => 'Salma Begum']);
        $voided = $this->bookSlot($this->staff(), '2026-12-07', 3, 500, ['mobile' => '01933333333', 'name' => 'Void Person']);
        $this->setPin();
        app(BookingService::class)->void($this->staff(), $voided->code, 'x', '482913', null);
        $staff = $this->staff();
        $this->actingAs($staff)->get('/bookings?q=01711111111')->assertSee('Collect ৳2,100')->assertSee('Online');
        $this->actingAs($staff)->get('/bookings?status=due')->assertSee('Rahim Uddin')->assertDontSee('Salma Begum')->assertDontSee('Void Person');
        $this->actingAs($staff)->get('/bookings?status=paid')->assertSee('Salma Begum')->assertDontSee('Rahim Uddin');
        $this->actingAs($staff)->get('/bookings?status=void')->assertSee('Void Person')->assertDontSee('Salma Begum');
        $this->actingAs($staff)->get('/bookings?source=online')->assertSee('Rahim Uddin')->assertDontSee('Salma Begum');
        $this->actingAs($staff)->get('/bookings?source=staff')->assertSee('Salma Begum')->assertDontSee('Rahim Uddin');
        $this->actingAs($staff)->get('/bookings?from=2026-12-06&to=2026-12-06')->assertSee('Salma Begum')->assertDontSee('Rahim Uddin')->assertDontSee('Void Person');
        $this->actingAs($staff)->get('/bookings?status=nonsense')->assertSessionHasErrors('status');
        $this->actingAs($this->pos())->get('/bookings')->assertForbidden();
        $this->assertNotNull($paid);
        $this->assertNotNull($due);
        // the calendar's register has the same search box
        $this->actingAs($staff)->get('/calendar?date=2026-12-05')->assertSee('Find any booking by mobile number');
    }
}
