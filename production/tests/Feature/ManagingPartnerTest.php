<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Models\User;
use App\Services\Ops\StaffService;
use App\Services\PermissionService;
use App\Support\Capabilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** R78: the Managing partner role. It has what the Owner has, except setting the void PIN, and nobody can change one in the app. */
class ManagingPartnerTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs('2026-12-02 10:00:00');
    }

    private function code(callable $f): ?string
    {
        try {
            $f();
        } catch (BookingException $e) {
            return $e->getMessage();
        }

        return null;
    }

    public function test_a_partner_has_every_permission_the_owner_has_except_the_void_pin(): void
    {
        $p = $this->partner();
        $perm = app(PermissionService::class);
        foreach (array_keys(Capabilities::ALL) as $key) {
            $this->assertSame($key !== 'pin.set', $perm->can($p, $key), "partner: $key");
            $this->assertSame(true, $perm->can($this->owner(), $key), "owner: $key");
        }
        $this->assertFalse(Capabilities::roleHasByDefault('partner', 'pin.set'));
        $this->assertTrue(Capabilities::roleHasByDefault('partner', 'staff.manage'));
        $this->assertFalse($perm->can($p->forceFill(['is_active' => false]), 'staff.manage'), 'a switched-off person has nothing');
    }

    public function test_the_owner_and_a_partner_can_add_a_partner_but_staff_cannot(): void
    {
        foreach ([$this->owner(), $this->partner()] as $by) {
            $login = '0171'.random_int(1000000, 9999999);
            $this->actingAs($by)->post('/staff', ['name' => 'Partner Two', 'login' => $login, 'role' => 'partner', 'password' => 'long-password-1', 'ticks_sent' => '1'])->assertSessionHas('status');
            $u = User::query()->where('login', $login)->firstOrFail();
            $this->assertSame('partner', $u->role);
            $this->assertSame(0, DB::table('user_permissions')->where('user_id', $u->id)->count(), 'a partner needs no stored permissions');
        }
        $this->actingAs($this->staff())->post('/staff', ['name' => 'X', 'login' => '01799999999', 'role' => 'partner', 'password' => 'long-password-1'])->assertForbidden();
        $this->actingAs($this->owner())->post('/staff', ['name' => 'X', 'login' => '01788888888', 'role' => 'owner', 'password' => 'long-password-1'])->assertSessionHasErrors();
        $this->assertSame(0, User::query()->where('login', '01788888888')->count(), 'nobody can add a second Owner');
    }

    public function test_nobody_can_change_switch_off_or_reset_the_owner_or_a_partner_in_the_app(): void
    {
        $owner = $this->owner();
        $a = $this->partner(['name' => 'Partner A', 'login' => '01711000001']);
        $b = $this->partner(['name' => 'Partner B', 'login' => '01711000002']);
        $hash = $b->password;
        $svc = app(StaffService::class);
        foreach ([[$a, $b], [$owner, $b], [$a, $owner], [$b, $a]] as [$by, $target]) {
            $who = $by->name.' on '.$target->name;
            $this->assertNotNull($this->code(fn () => $svc->update($by, $target->id, 'New Name', 'staff')), "rename/role: $who");
            $this->assertNotNull($this->code(fn () => $svc->setActive($by, $target->id, false)), "switch off: $who");
            $this->assertNotNull($this->code(fn () => $svc->resetPassword($by, $target->id, 'brand-new-password')), "password: $who");
            $this->assertNotNull($this->code(fn () => $svc->applyTicks($by, $target->id, [])), "ticks: $who");
            $this->actingAs($by)->post("/staff/{$target->id}", ['name' => 'Hacked', 'role' => 'staff', 'ticks_sent' => '1'])->assertSessionHasErrors();
            $this->actingAs($by)->post("/staff/{$target->id}/active", ['active' => 0])->assertSessionHasErrors();
            $this->actingAs($by)->post("/staff/{$target->id}/password", ['password' => 'brand-new-password'])->assertSessionHasErrors();
        }
        $b->refresh();
        $this->assertSame(['Partner B', 'partner', true, $hash], [$b->name, $b->role, (bool) $b->is_active, $b->password], 'nothing changed');
        $this->assertSame('owner', $owner->fresh()->role);
        // a person can still change their OWN password through the same door
        $this->assertNull($this->code(fn () => $svc->resetPassword($a, $a->id, 'my-own-new-password')));
    }

    public function test_staff_can_still_be_managed_by_a_partner_and_cannot_be_made_a_partner_by_an_edit(): void
    {
        $p = $this->partner();
        $s = $this->staff(['name' => 'Rafi']);
        $this->actingAs($p)->post("/staff/{$s->id}", ['name' => 'Rafi K', 'role' => 'pos_operator', 'ticks_sent' => '1'])->assertSessionHas('status');
        $this->assertSame(['Rafi K', 'pos_operator'], [$s->fresh()->name, $s->fresh()->role]);
        $this->actingAs($p)->post("/staff/{$s->id}", ['name' => 'Rafi K', 'role' => 'partner', 'ticks_sent' => '1'])->assertSessionHasErrors();
        $this->assertSame('pos_operator', $s->fresh()->role, 'a staff edit never makes a partner');
        $this->actingAs($p)->post("/staff/{$s->id}/active", ['active' => 0])->assertSessionHas('status');
        $this->assertFalse((bool) $s->fresh()->is_active);
    }

    public function test_the_void_pin_can_be_set_only_by_the_owner_but_a_partner_can_use_it(): void
    {
        $p = $this->partner();
        $this->actingAs($p)->post('/settings/pin', ['pin' => '123456', 'pin_confirmation' => '123456'])->assertForbidden();
        $this->assertNull($this->owner()->fresh()->pin_hash);
        $this->actingAs($this->owner())->post('/settings/pin', ['pin' => '482913', 'pin_confirmation' => '482913'])->assertSessionHas('status');
        $this->actingAs($p)->get('/settings')->assertOk()->assertSee('Settings');
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $this->actingAs($p)->post("/bookings/{$b->code}/void", ['reason' => 'test', 'pin' => '482913'])->assertSessionDoesntHaveErrors();
        $this->assertSame('voided', $b->fresh()->status);
    }

    public function test_a_partner_reaches_the_owner_pages_and_staff_do_not(): void
    {
        $p = $this->partner();
        foreach (['/dashboard', '/settings', '/staff', '/prices', '/reports', '/admin/health', '/audit', '/online', '/expenses', '/cash', '/maintenance'] as $u) {
            $this->actingAs($p)->get($u)->assertOk();
        }
        $this->actingAs($p)->get('/dashboard')->assertSee('Managing partner');
        $this->actingAs($this->staff())->get('/staff')->assertForbidden();
    }

    public function test_the_owner_and_a_partner_change_their_own_name_in_the_profile_and_nobody_else_can(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->post('/profile/name', ['name' => 'Khulna Turf'])->assertRedirect(route('profile'));
        $this->assertSame('Khulna Turf', $owner->fresh()->name);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'profile.name_set')->count());
        $p = $this->partner(['name' => 'Old Name']);
        $this->actingAs($p)->post('/profile/name', ['name' => 'Partner One'])->assertSessionHasNoErrors();
        $this->assertSame('Partner One', $p->fresh()->name);
        $this->actingAs($p)->get('/profile')->assertOk()->assertSee('Name shown for this login')->assertSee('Managing partner');
        $this->actingAs($p)->post('/profile/name', ['name' => '   '])->assertSessionHasErrors('name');
        $s = $this->staff(['name' => 'Rafi']);
        $this->actingAs($s)->post('/profile/name', ['name' => 'Boss'])->assertForbidden();
        $this->assertSame('Rafi', $s->fresh()->name);
        $this->actingAs($s)->get('/profile')->assertOk()->assertDontSee('Name shown for this login');
    }

    public function test_the_staff_page_lists_partners_without_edit_buttons_and_offers_the_role_when_adding(): void
    {
        $this->partner(['name' => 'Partner Z', 'login' => '01711000009']);
        $html = $this->actingAs($this->owner())->get('/staff')->assertOk()->assertSee('Managing partner')->assertSee('Partner Z')->getContent();
        $this->assertStringContainsString('<option value="partner"', $html);
        $this->assertStringNotContainsString('name="active"', explode('Partner Z', $html)[1] ?? '', 'no switch-off button for a partner');
    }
}
