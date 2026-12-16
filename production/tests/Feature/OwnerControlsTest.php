<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Booking\HoldService;
use App\Services\Booking\ReservationService;
use App\Services\Feed\FeedService;
use App\Services\Ops\StaffService;
use App\Services\PermissionService;
use App\Services\Settings;
use App\Support\Capabilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** Owner controls (R53): public days, dashboard tabs, and the full per-person feature list. */
class OwnerControlsTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
        $this->root = sys_get_temp_dir().'/kt-offers-'.bin2hex(random_bytes(4));
        mkdir($this->root, 0775, true);
        config(['feed.root' => $this->root]);
    }

    private string $root;

    protected function tearDown(): void
    {
        shell_exec('rm -rf '.escapeshellarg($this->root));
        parent::tearDown();
    }

    private function perm(): PermissionService
    {
        $p = app(PermissionService::class);
        $p->flush();

        return $p;
    }

    // ---------- public days ----------
    public function test_the_owner_sets_how_many_days_the_public_can_see_and_the_public_site_follows_it(): void
    {
        $o = $this->owner();
        $this->actingAs($o)->get('/settings')->assertOk()->assertSee('public_slots_days', false);
        $this->actingAs($o)->post('/settings/general', ['staff_advance_days' => 60, 'public_slots_days' => 10, 'hold_minutes' => 5, 'online_min_advance' => 500, 'online_hold_minutes' => 10])->assertSessionHasNoErrors();
        $this->assertSame(10, (int) app(Settings::class)->get('public_slots_days'));
        $this->get('/slots')->assertOk()->assertSee('10 days', false)->assertDontSee('60 days', false);
        $this->getJson('/api/public/slots?date=2026-12-12')->assertOk();            // 10 days from 2 Dec
        $this->getJson('/api/public/slots?date=2026-12-13')->assertStatus(422);
        $this->actingAs($o)->post('/settings/general', ['staff_advance_days' => 60, 'public_slots_days' => 0, 'hold_minutes' => 5, 'online_min_advance' => 500, 'online_hold_minutes' => 10])->assertSessionHasErrors('public_slots_days');
        $this->actingAs($this->staff())->post('/settings/general', ['public_slots_days' => 5])->assertForbidden();
    }

    // ---------- dashboard ----------
    public function test_the_dashboard_has_separate_today_upcoming_and_money_tabs_with_the_right_counts(): void
    {
        $staff = $this->staff();
        $this->bookSlot($staff, '2026-12-02', 14, 500);     // played today, made today
        $this->bookSlot($staff, '2026-12-05', 14, 500);     // future, made today
        $this->bookSlot($staff, '2026-12-05', 13, 500);
        $this->bookSlot($staff, '2026-12-20', 14, 500);     // future, beyond 7 days
        $page = $this->actingAs($staff)->get('/dashboard')->assertOk();
        $page->assertSee('Slots booked today')->assertSee('Bookings made today')->assertSee('Upcoming')->assertSee('Money');
        $page = $this->actingAs($staff)->get('/dashboard?tab=upcoming')->assertOk();
        $page->assertSee('Future bookings')->assertSee('Next 7 days');
        $this->assertMatchesRegularExpression('/Future bookings.*?<strong>\s*3\s*<\/strong>/s', $page->getContent(), 'three bookings are for later days');
        $this->assertMatchesRegularExpression('/Next 7 days<\/span>.*?<strong>\s*2\s*<\/strong>/s', $page->getContent(), 'two of them fall inside 7 days');
        $today = $this->actingAs($staff)->get('/dashboard')->getContent();
        $this->assertMatchesRegularExpression('/Slots booked today.*?<strong>\s*1 /s', $today);
        $this->assertMatchesRegularExpression('/Bookings made today.*?<strong>\s*4\s*<\/strong>/s', $today, 'all four were made today');
        $this->actingAs($staff)->get('/dashboard?tab=money')->assertOk()->assertSee('Today’s collection');
        // a shop operator sees neither the booking tabs nor the money tab
        $this->actingAs($this->pos())->get('/dashboard?tab=upcoming')->assertOk()->assertDontSee('Future bookings');
    }

    // ---------- staff access list ----------
    public function test_every_feature_can_be_ticked_except_adding_staff_and_new_people_start_with_todays_staff_defaults(): void
    {
        $tick = StaffService::tickable();
        $this->assertNotContains('staff.manage', $tick);
        $this->assertSame(count(Capabilities::keys()) - 1, count($tick), 'all the others are tickable');
        $o = $this->owner();
        $page = $this->actingAs($o)->get('/staff')->assertOk();
        $page->assertSee('What this person may use')->assertSee('name="perm_prices_edit"', false)->assertSee('name="perm_settings_manage"', false)->assertDontSee('name="perm_staff_manage"', false);
        // add a person with the defaults (nothing changed on the form)
        $defaults = array_values(array_filter($tick, fn ($k) => Capabilities::roleHasByDefault('staff', $k)));
        $form = ['name' => 'Rafi', 'login' => '01712340000', 'role' => 'staff', 'password' => 'long-password-1', 'ticks_sent' => '1'];
        foreach ($defaults as $k) {
            $form['perm_'.str_replace('.', '_', $k)] = '1';
        }
        $this->actingAs($o)->post('/staff', $form)->assertSessionHas('status');
        $u = User::query()->where('login', '01712340000')->firstOrFail();
        $this->assertSame(0, DB::table('user_permissions')->where('user_id', $u->id)->count(), 'the defaults need no stored changes');
        foreach ($tick as $k) {
            $this->assertSame(Capabilities::roleHasByDefault('staff', $k), $this->perm()->can($u, $k), $k);
        }
    }

    public function test_the_owner_can_turn_features_on_and_off_for_one_person_and_it_is_enforced_and_audited(): void
    {
        $o = $this->owner();
        $s = $this->staff();
        $this->assertFalse($this->perm()->can($s, 'settings.manage'));
        $this->assertTrue($this->perm()->can($s, 'booking.create'));
        $ticks = array_values(array_filter(StaffService::tickable(), fn ($k) => Capabilities::roleHasByDefault('staff', $k) && $k !== 'booking.create'));
        $ticks[] = 'settings.manage';
        $form = ['name' => $s->name, 'role' => 'staff', 'ticks_sent' => '1'];
        foreach ($ticks as $k) {
            $form['perm_'.str_replace('.', '_', $k)] = '1';
        }
        $this->actingAs($o)->post("/staff/{$s->id}", $form)->assertSessionHas('status');
        $this->assertTrue($this->perm()->can($s->fresh(), 'settings.manage'), 'turned ON');
        $this->assertFalse($this->perm()->can($s->fresh(), 'booking.create'), 'turned OFF although it is a default');
        $this->actingAs($s->fresh())->get('/settings')->assertOk();
        $this->actingAs($s->fresh())->get('/bookings/create')->assertForbidden();
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'permission.override')->count(), 'only the two changes were stored');
        // saving the same list again changes nothing
        $this->actingAs($o)->post("/staff/{$s->id}", $form)->assertSessionHas('status');
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'permission.override')->count());
        // the list can be put back to the defaults
        $back = ['name' => $s->name, 'role' => 'staff', 'ticks_sent' => '1'];
        foreach (array_filter(StaffService::tickable(), fn ($k) => Capabilities::roleHasByDefault('staff', $k)) as $k) {
            $back['perm_'.str_replace('.', '_', $k)] = '1';
        }
        $this->actingAs($o)->post("/staff/{$s->id}", $back);
        $this->assertSame(0, DB::table('user_permissions')->where('user_id', $s->id)->count());
    }

    public function test_staff_manage_can_never_be_given_and_only_the_owner_can_tick(): void
    {
        $o = $this->owner();
        $s = $this->staff();
        $this->actingAs($o)->post("/staff/{$s->id}", ['name' => $s->name, 'role' => 'staff', 'ticks_sent' => '1', 'perm_staff_manage' => '1']);
        $this->assertFalse($this->perm()->can($s->fresh(), 'staff.manage'));
        $this->actingAs($s)->post("/staff/{$s->id}", ['name' => 'x', 'role' => 'staff', 'ticks_sent' => '1'])->assertForbidden();
        $this->actingAs($s)->get('/staff')->assertForbidden();
    }

    // ---------- offer banners ----------
    private function banner(array $o = []): array
    {
        return array_merge(['picture' => UploadedFile::fake()->image('b.jpg', 1600, 900), 'title' => 'Friday cup'], $o);
    }

    public function test_the_owner_uploads_offer_banners_and_the_public_slot_page_shows_them_with_a_caption_and_a_link(): void
    {
        $o = $this->owner();
        $page = $this->actingAs($o)->get('/admin/feed')->assertOk();
        $page->assertSee('Offer banners')->assertSee('1600 × 900')->assertSee('16:9');
        $this->actingAs($o)->post('/admin/offers', $this->banner(['link_url' => 'https://wa.me/8801700000000']))->assertSessionHas('status');
        $row = DB::table('offer_banners')->first();
        $this->assertFileExists($this->root.'/'.$row->image_path);
        $html = $this->get('/slots')->assertOk()->getContent();
        $this->assertStringContainsString('class="pub-offers"', $html);
        $this->assertStringContainsString('Friday cup', $html);
        $this->assertStringContainsString('href="https://wa.me/8801700000000"', $html);
        $this->assertStringContainsString('rel="noopener noreferrer"', $html);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'offer.create')->count());
        $this->get('/slots')->assertDontSee('po-dots', false);                       // one banner: no dots
    }

    public function test_hidden_and_ended_banners_are_not_public_and_at_most_five_can_exist(): void
    {
        $o = $this->owner();
        for ($i = 1; $i <= 5; $i++) {
            $this->actingAs($o)->post('/admin/offers', $this->banner(['title' => 'Cup '.chr(64 + $i)]))->assertSessionHas('status');
        }
        $this->actingAs($o)->post('/admin/offers', $this->banner(['title' => 'Sixth']))->assertSessionHasErrors();
        $this->assertSame(5, DB::table('offer_banners')->count());
        $ids = DB::table('offer_banners')->orderBy('id')->pluck('id')->all();
        $this->actingAs($o)->post("/admin/offers/{$ids[0]}", ['title' => 'Cup A', 'ends_on' => '2026-12-01'])->assertSessionHas('status');      // ended yesterday (today = 2 Dec) and "hidden" (no is_active)
        $this->actingAs($o)->post("/admin/offers/{$ids[1]}", ['title' => 'Cup B', 'ends_on' => '2026-12-02', 'is_active' => '1']);              // last day = today: still shown
        $this->actingAs($o)->post("/admin/offers/{$ids[2]}", ['title' => 'Cup C']);                                                           // switched off
        $html = $this->get('/slots')->getContent();
        $this->assertStringNotContainsString('Cup A', $html);
        $this->assertStringContainsString('Cup B', $html);
        $this->assertStringNotContainsString('Cup C', $html);
        $this->assertStringContainsString('Cup E', $html);
        $this->assertStringContainsString('po-dots', $html);
    }

    public function test_banner_rules_only_https_links_real_pictures_and_only_people_who_may_manage_the_feed(): void
    {
        $o = $this->owner();
        $this->post('/admin/offers', $this->banner())->assertRedirect('/login');
        $this->actingAs($o)->post('/admin/offers', $this->banner(['link_url' => 'javascript:alert(1)']))->assertSessionHasErrors();
        $this->actingAs($o)->post('/admin/offers', $this->banner(['link_url' => 'http://example.com']))->assertSessionHasErrors();
        $this->actingAs($o)->post('/admin/offers', ['title' => 'no picture'])->assertSessionHasErrors();
        $this->actingAs($o)->post('/admin/offers', ['picture' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors();
        $this->assertSame(0, DB::table('offer_banners')->count());
        $this->actingAs($this->staff())->post('/admin/offers', $this->banner())->assertForbidden();
        // a script in the caption is printed as text
        $this->actingAs($o)->post('/admin/offers', $this->banner(['title' => '<script>alert(1)</script>']));
        $this->assertStringNotContainsString('<script>alert(1)</script>', $this->get('/slots')->getContent());
    }

    public function test_deleting_a_banner_removes_its_picture_and_the_daily_sweep_keeps_live_banner_pictures(): void
    {
        $o = $this->owner();
        $this->actingAs($o)->post('/admin/offers', $this->banner());
        $row = DB::table('offer_banners')->first();
        touch($this->root.'/'.$row->image_path, time() - 3 * 86400);
        $this->nowIs('2026-12-02 10:00:00');
        app(FeedService::class)->purgeExpired();
        $this->assertFileExists($this->root.'/'.$row->image_path, 'a banner picture is never swept as an orphan');
        $this->actingAs($o)->post("/admin/offers/{$row->id}/delete")->assertSessionHas('status');
        $this->assertFileDoesNotExist($this->root.'/'.$row->image_path);
        $this->assertSame(0, DB::table('offer_banners')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'offer.delete')->count());
    }

    // ---------- audit filter by kind of action (R56) ----------
    public function test_the_audit_page_can_be_filtered_by_kind_of_action_and_shows_plain_words(): void
    {
        $o = $this->owner();
        $s = $this->staff();
        $this->nowIs('2026-12-02 10:00:00');
        $this->bookSlot($s, '2026-12-05', 14, 500);                                   // booking.create
        $h = app(HoldService::class)->create($s, '2026-12-05', 13);
        $r = app(ReservationService::class)->reserve($s, ['hold_id' => $h['hold_id'], 'request_key' => $this->uuid(), 'name' => 'Karim', 'mobile' => '01811111111']);   // reservation.create
        app(ReservationService::class)->release($o, $r->id);  // reservation.release
        $page = $this->actingAs($o)->get('/audit')->assertOk();
        $page->assertSee('Reserved / held slots')->assertSee('Bookings')->assertSee('Everything');
        $res = $this->actingAs($o)->get('/audit?group=reserved')->assertOk()->assertSee('Slot reserved (hold for customer)')->assertSee('Reservation released');
        $res->assertDontSee('Booking made')->assertDontSee('booking.create');
        $book = $this->actingAs($o)->get('/audit?group=bookings')->assertOk()->assertSee('Booking made');
        $book->assertDontSee('reservation.create')->assertDontSee('Reservation released');
        // combined with one person and with an action prefix; an unknown group is ignored
        $this->actingAs($o)->get('/audit?group=reserved&user='.$o->id)->assertSee('Reservation released')->assertDontSee('Slot reserved (hold for customer)');
        $this->actingAs($o)->get('/audit?group=reserved&action=reservation.rel')->assertSee('Reservation released')->assertDontSee('Slot reserved (hold');
        $this->actingAs($o)->get('/audit?group=nonsense')->assertOk()->assertSee('Booking made')->assertSee('Reservation released');
        $this->actingAs($s)->get('/audit?group=reserved')->assertForbidden();
    }

    // ---------- mobile numbers with the country code (R59) ----------
    public function test_a_booking_accepts_the_number_with_plus_88_and_stores_it_in_the_usual_form(): void
    {
        $staff = $this->staff();
        foreach (['+8801997509956', '8801997509956', '+88 01997-509956', '01997509956'] as $i => $typed) {
            $h = app(HoldService::class)->create($staff, '2026-12-05', 10 + $i);
            $this->actingAs($staff)->post('/bookings', ['hold_id' => $h['hold_id'], 'request_key' => $this->uuid(), 'mobile' => $typed, 'name' => 'Karim', 'payment_amount' => '500', 'method' => 'cash', 'discount_type' => 'none', 'discount_value' => '0'])->assertSessionHasNoErrors();
        }
        $this->assertSame(4, DB::table('bookings')->where('customer_mobile_snapshot', '01997509956')->count(), 'all four are stored as 01997509956');
        $this->assertSame(1, DB::table('customers')->where('mobile', '01997509956')->count(), 'one customer, not four');
        $h = app(HoldService::class)->create($staff, '2026-12-05', 14);
        $this->actingAs($staff)->post('/bookings', ['hold_id' => $h['hold_id'], 'request_key' => $this->uuid(), 'mobile' => '+8801097509956', 'name' => 'K', 'payment_amount' => '500', 'method' => 'cash'])->assertSessionHasErrors('booking');
        $this->actingAs($staff)->getJson('/api/customers/lookup?mobile=%2B8801997509956')->assertOk()->assertJson(['name' => 'Karim']);
        $this->actingAs($staff)->getJson('/api/customers/lookup?mobile=123')->assertStatus(422);
    }

    public function test_reservation_test_sms_staff_login_and_sign_in_take_plus_88_too(): void
    {
        $staff = $this->staff();
        $h = app(HoldService::class)->create($staff, '2026-12-05', 13);
        $this->actingAs($staff)->post('/reservations', ['hold_id' => $h['hold_id'], 'request_key' => $this->uuid(), 'name' => 'Loyal', 'mobile' => '+8801811112222'])->assertSessionHasNoErrors();
        $this->assertSame('01811112222', DB::table('slot_reservations')->value('customer_mobile'));
        // the Owner adds a person typing +88 and the login is stored without it; the person can sign in either way
        $o = $this->owner();
        $this->actingAs($o)->post('/staff', ['name' => 'Rafi', 'login' => '+8801712340000', 'role' => 'staff', 'password' => 'long-password-1'])->assertSessionHas('status');
        $this->assertSame(1, DB::table('users')->where('login', '01712340000')->count());
        auth()->logout();
        $this->post('/login', ['login' => '+8801712340000', 'password' => 'long-password-1'])->assertRedirect();
        $this->assertAuthenticated();
        auth()->logout();
        $this->post('/login', ['login' => '01712340000', 'password' => 'long-password-1'])->assertRedirect();
        $this->assertAuthenticated();
    }

    /** Found live (2026-12-15): an update whose database step was not finished left the new permission "booking.late" without its row, and saving a person's tick list gave a 500. It now adds what is missing and saves. */
    public function test_saving_the_tick_list_still_works_when_a_new_permission_row_is_missing(): void
    {
        $o = $this->owner();
        $s = $this->staff();
        $id = DB::table('permissions')->where('key', 'booking.late')->value('id');
        DB::table('role_permissions')->where('permission_id', $id)->delete();
        DB::table('permissions')->where('id', $id)->delete();   // what a half-finished update leaves
        $ticks = array_values(array_filter(StaffService::tickable(), fn ($k) => Capabilities::roleHasByDefault('staff', $k) && $k !== 'booking.late'));
        $form = ['name' => $s->name, 'role' => 'staff', 'ticks_sent' => '1'];
        foreach ($ticks as $k) {
            $form['perm_'.str_replace('.', '_', $k)] = '1';
        }
        $this->actingAs($o)->post("/staff/{$s->id}", $form)->assertSessionHas('status');
        $this->assertNotNull(DB::table('permissions')->where('key', 'booking.late')->value('id'), 'the missing row is back');
        $this->assertFalse($this->perm()->can($s->fresh(), 'booking.late'), 'and the person\'s "off" was saved');
        $this->assertTrue($this->perm()->can($this->staff(), 'booking.create'), 'role defaults are intact');
    }

    /** R75: Settings is split into tabs. Every card still exists on the one page (so a browser without scripts sees them all, as before); each card names its tab. */
    public function test_the_settings_page_names_a_tab_for_every_card(): void
    {
        $html = $this->actingAs($this->owner())->get('/settings')->assertOk()->getContent();
        foreach (['General', 'Public site', 'Online payment', 'SMS', 'Email', 'Prices'] as $label) {
            $this->assertStringContainsString('>'.$label.'<', $html, "tab: $label");
        }
        preg_match_all('/<form class="card" data-tab="([a-z]+)"/', $html, $m);
        $this->assertSame(11, count($m[1]), 'every settings card belongs to a tab');
        $tabs = array_values(array_unique($m[1]));
        sort($tabs);
        $this->assertSame(['email', 'general', 'payment', 'public', 'sms'], $tabs);
        $this->assertStringContainsString('ticked in the <b>General</b> tab', $html);
        // somebody who may not manage settings never sees the page
        $this->actingAs($this->staff())->get('/settings')->assertForbidden();
    }
}
