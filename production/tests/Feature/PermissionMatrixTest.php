<?php

namespace Tests\Feature;

use App\Services\PermissionService;
use App\Support\Capabilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** The matrix below is copied by hand from docs/06-PERMISSIONS.md (✅ = y, 🔑 = k, ⚙ and — = n for Staff by default). */
class PermissionMatrixTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    /** key => [owner, staff, pos_operator] */
    public const DOC = [
        'booking.view' => ['y', 'y', 'n'],
        'booking.create' => ['y', 'y', 'n'],
        'booking.book_far' => ['y', 'n', 'n'],
        'booking.discount' => ['y', 'y', 'n'],
        'booking.collect' => ['y', 'y', 'n'],
        'booking.late' => ['y', 'y', 'n'],
        'booking.refund' => ['y', 'y', 'n'],
        'booking.void' => ['k', 'k', 'n'],
        'receipt.print' => ['y', 'y', 'n'],
        'entry.authorize' => ['y', 'y', 'n'],
        'qr.full' => ['y', 'y', 'n'],
        'qr.verify' => ['y', 'y', 'n'],
        'prices.edit' => ['y', 'n', 'n'],
        'maintenance.manage' => ['y', 'n', 'n'],
        'retail.checkout' => ['y', 'y', 'y'],
        'retail.history' => ['y', 'y', 'y'],
        'inventory.manage' => ['y', 'n', 'n'],
        'retail.refund' => ['y', 'k', 'n'],
        'expense.add' => ['y', 'y', 'n'],
        'expense.void' => ['y', 'k', 'n'],
        'cash.count' => ['y', 'y', 'n'],
        'cash.adjust' => ['y', 'y', 'n'],
        'cash.opening' => ['y', 'y', 'n'],
        'report.daily' => ['y', 'y', 'n'],
        'reports.finance' => ['y', 'n', 'n'],
        'scoreboard.control' => ['y', 'y', 'n'],
        'scoreboard.view' => ['y', 'y', 'n'],
        'streaming.manage' => ['y', 'n', 'n'],
        'live.public_toggle' => ['y', 'n', 'n'],
        'news.manage' => ['y', 'n', 'n'],
        'watch.reprint' => ['y', 'y', 'n'],
        'staff.manage' => ['y', 'n', 'n'],
        'settings.manage' => ['y', 'n', 'n'],
        'audit.view' => ['y', 'n', 'n'],
        'pin.set' => ['y', 'n', 'n'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_the_matrix_covers_every_permission_key_and_nothing_else(): void
    {
        $this->assertEqualsCanonicalizing(Capabilities::keys(), array_keys(self::DOC));
    }

    public function test_every_role_gets_exactly_what_the_document_says(): void
    {
        $users = ['owner' => $this->owner(), 'staff' => $this->staff(), 'pos_operator' => $this->pos()];
        foreach (self::DOC as $key => [$o, $s, $p]) {
            foreach (['owner' => $o, 'staff' => $s, 'pos_operator' => $p] as $role => $cell) {
                $expected = $cell !== 'n';
                $this->assertSame($expected, Gate::forUser($users[$role])->allows($key), "{$role} / {$key}");
                $this->assertSame($cell === 'k', Capabilities::needsPin($role, $key), "PIN flag {$role} / {$key}");
            }
        }
    }

    public function test_unknown_permissions_guests_and_inactive_users_are_always_refused(): void
    {
        $p = app(PermissionService::class);
        $this->assertFalse($p->can($this->owner(), 'does.not.exist'));
        $this->assertFalse($p->can(null, 'booking.view'));
        $this->assertFalse($p->can($this->staff(['is_active' => false]), 'booking.view'));
        $owner = $this->owner();
        $owner->update(['is_active' => false]);
        $this->assertFalse($p->can($owner->fresh(), 'booking.view'));
    }

    public function test_the_owner_can_give_staff_a_gear_permission_and_take_it_back(): void
    {
        $staff = $this->staff();
        $p = app(PermissionService::class);
        $this->assertFalse($p->can($staff, 'prices.edit'));
        $p->setUserOverride($this->owner(), $staff, 'prices.edit', true);
        $this->assertTrue($p->can($staff, 'prices.edit'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'permission.override', 'subject_id' => $staff->id]);
        $p->setUserOverride($this->owner(), $staff, 'prices.edit', null);
        $this->assertFalse($p->can($staff, 'prices.edit'));
    }

    public function test_an_owner_denial_beats_the_role_default(): void
    {
        $staff = $this->staff();
        $p = app(PermissionService::class);
        $this->assertTrue($p->can($staff, 'booking.view'));
        $p->setUserOverride($this->owner(), $staff, 'booking.view', false);
        $this->assertFalse($p->can($staff, 'booking.view'));
    }

    public function test_staff_cannot_hand_out_permissions(): void
    {
        $staff = $this->staff();
        $this->expectException(HttpException::class);
        app(PermissionService::class)->setUserOverride($staff, $staff, 'prices.edit', true);
    }

    public function test_routes_obey_the_matrix_for_every_role(): void
    {
        $this->get('/prices')->assertRedirect('/login');
        $routes = ['/settings' => 'settings.manage', '/prices' => 'prices.edit', '/calendar' => 'booking.view', '/verify' => 'qr.verify', '/pos' => 'retail.checkout', '/pos/sales' => 'retail.history', '/products' => 'inventory.manage', '/expenses' => 'expense.add', '/cash' => 'cash.count', '/reports/daily' => 'report.daily', '/reports' => 'reports.finance'];
        foreach ($routes as $url => $key) {
            foreach (['owner' => $this->owner(), 'staff' => $this->staff(), 'pos_operator' => $this->pos()] as $role => $user) {
                $r = $this->actingAs($user)->get($url);
                Gate::forUser($user)->allows($key) ? $r->assertOk() : $r->assertForbidden();
            }
        }
    }

    public function test_only_the_owner_can_post_the_pin_and_general_settings(): void
    {
        $this->actingAs($this->staff())->post('/settings/pin', ['pin' => '123456', 'pin_confirmation' => '123456'])->assertForbidden();
        $this->actingAs($this->staff())->post('/settings/general', ['staff_advance_days' => 30, 'hold_minutes' => 5])->assertForbidden();
        $this->actingAs($this->pos())->post('/settings/pin', ['pin' => '123456', 'pin_confirmation' => '123456'])->assertForbidden();
    }
}
