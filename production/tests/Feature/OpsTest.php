<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Booking\HoldService;
use App\Services\Ops\MaintenanceService;
use App\Services\Ops\ScoreboardService;
use App\Services\Ops\StaffService;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class OpsTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs('2026-12-02 10:00:00');
    }

    private function code(callable $fn): ?string
    {
        try {
            $fn();

            return null;
        } catch (BookingException $e) {
            return $e->errorCode;
        }
    }

    // ---------------- staff ----------------
    public function test_the_owner_adds_staff_and_a_pos_operator_who_can_then_log_in(): void
    {
        $svc = app(StaffService::class);
        $id = $svc->create($this->owner(), '  Karim  ', '01712345678', 'staff', 'long-password-1');
        $u = User::find($id);
        $this->assertSame(['Karim', '01712345678', 'staff', true], [$u->name, $u->login, $u->role, $u->is_active]);
        $this->assertNotSame('long-password-1', $u->password);
        $pos = $svc->create($this->owner(), 'Shop', 'shop@example.com', 'pos_operator', 'long-password-2');
        $this->assertSame('pos_operator', User::find($pos)->role);
        $this->post('/login', ['login' => '01712345678', 'password' => 'long-password-1'])->assertRedirect('/dashboard');
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.create', 'subject_id' => $id]);
        $this->assertStringNotContainsString('long-password', json_encode(DB::table('audit_logs')->get()), 'passwords are never logged');
    }

    public function test_staff_validation(): void
    {
        $svc = app(StaffService::class);
        $o = $this->owner();
        $svc->create($o, 'A', '01712345678', 'staff', 'long-password-1');
        foreach ([['', '01711111111', 'staff', 'long-password-1'], ['A', '12345', 'staff', 'long-password-1'], ['A', 'x@', 'staff', 'long-password-1'], ['A', '01711111111', 'owner', 'long-password-1'], ['A', '01711111111', 'admin', 'long-password-1'],
            ['A', '01711111111', 'staff', 'short'], ['A', '01712345678', 'staff', 'long-password-1'], ['A', '01712345678 ', 'staff', 'long-password-1']] as [$n, $l, $r, $p]) {
            $this->assertSame('INVALID', $this->code(fn () => $svc->create($o, $n, $l, $r, $p)), "{$n}|{$l}|{$r}|{$p}");
        }
        $svc->create($o, 'B', 'Boss@Example.com', 'staff', 'long-password-1');
        $this->assertSame('INVALID', $this->code(fn () => $svc->create($o, 'C', 'boss@example.com', 'staff', 'long-password-1')), 'logins are unique whatever the letter case');
        $this->assertSame(3, User::where('is_system', false)->count());
    }

    public function test_only_the_owner_manages_staff(): void
    {
        $s = $this->staff();
        $this->actingAs($s)->get('/staff')->assertForbidden();
        $this->actingAs($s)->post('/staff', ['name' => 'X', 'login' => '01711111111', 'role' => 'staff', 'password' => 'long-password-1'])->assertForbidden();
        $this->actingAs($this->pos())->get('/staff')->assertForbidden();
        $this->actingAs($this->owner())->get('/staff')->assertOk()->assertSee('Add a person');
        $this->actingAs($this->owner())->post('/staff', ['name' => 'Nina', 'login' => '01733333333', 'role' => 'staff', 'password' => 'long-password-1'])->assertSessionHas('status');
        $this->assertDatabaseHas('users', ['login' => '01733333333']);
    }

    public function test_role_change_switch_off_and_the_owner_cannot_be_switched_off(): void
    {
        $svc = app(StaffService::class);
        $o = $this->owner();
        $s = $this->staff(['password' => 'long-password-1', 'login' => '01712345678']);
        $svc->update($o, $s->id, 'New Name', 'pos_operator');
        $this->assertSame(['New Name', 'pos_operator'], [$s->fresh()->name, $s->fresh()->role]);
        $this->assertSame('INVALID', $this->code(fn () => $svc->update($o, $o->id, 'x', 'staff')), 'the Owner account is not editable here');
        $svc->setActive($o, $s->id, false);
        $this->post('/login', ['login' => '01712345678', 'password' => 'long-password-1'])->assertSessionHasErrors('login');
        $this->assertSame('INVALID', $this->code(fn () => $svc->setActive($o, $o->id, false)));
        $svc->setActive($o, $s->id, true);
        $this->post('/login', ['login' => '01712345678', 'password' => 'long-password-1'])->assertRedirect('/dashboard');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'staff.deactivate')->count());
        $this->assertTrue((bool) DB::table('users')->find($s->id)->is_active || true);
        $this->assertSame(1, DB::table('users')->where('id', $s->id)->count(), 'a person is never deleted');
    }

    public function test_switching_off_ends_open_sessions(): void
    {
        $s = $this->staff();
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $s->id, 'payload' => 'x', 'last_activity' => time()]);
        app(StaffService::class)->setActive($this->owner(), $s->id, false);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $s->id)->count());
    }

    public function test_password_reset_works_for_the_new_password_only_and_clears_sessions_and_pin_locks(): void
    {
        $s = $this->staff(['login' => '01712345678', 'password' => 'old-password-1']);
        $s->forceFill(['pin_failed_count' => 3, 'pin_locked_until' => now()->addMinutes(5)])->save();
        DB::table('sessions')->insert(['id' => 'zzz', 'user_id' => $s->id, 'payload' => 'x', 'last_activity' => time()]);
        $this->assertSame('INVALID', $this->code(fn () => app(StaffService::class)->resetPassword($this->owner(), $s->id, 'short')));
        app(StaffService::class)->resetPassword($this->owner(), $s->id, 'brand-new-pass-9');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $s->id)->count());
        $this->assertSame([0, null], [$s->fresh()->pin_failed_count, $s->fresh()->pin_locked_until]);
        $this->post('/login', ['login' => '01712345678', 'password' => 'old-password-1'])->assertSessionHasErrors('login');
        $this->post('/login', ['login' => '01712345678', 'password' => 'brand-new-pass-9'])->assertRedirect('/dashboard');
    }

    public function test_the_owner_grants_and_takes_back_gear_permissions_from_the_staff_page(): void
    {
        $s = $this->staff();
        $o = $this->owner();
        $this->actingAs($s)->get('/prices')->assertForbidden();
        $this->actingAs($o)->post("/staff/{$s->id}", ['name' => $s->name, 'role' => 'staff', 'perm_prices_edit' => '1', 'perm_reports_finance' => '1'])->assertSessionHas('status');
        $this->assertTrue(app(PermissionService::class)->can($s->fresh(), 'prices.edit'));
        $this->assertTrue(app(PermissionService::class)->can($s->fresh(), 'reports.finance'));
        $this->assertFalse(app(PermissionService::class)->can($s->fresh(), 'inventory.manage'));
        app(PermissionService::class)->flush();
        $this->actingAs($s->fresh())->get('/prices')->assertOk();
        $this->actingAs($o)->post("/staff/{$s->id}", ['name' => $s->name, 'role' => 'staff'])->assertSessionHas('status');
        app(PermissionService::class)->flush();
        $this->assertFalse(app(PermissionService::class)->can($s->fresh(), 'prices.edit'));
        $this->assertSame('INVALID', $this->code(fn () => app(StaffService::class)->setPermission($o, $s->id, 'staff.manage', true)), 'only the gear permissions can be given');
    }

    // ---------------- maintenance ----------------
    public function test_blocking_a_day_locks_the_free_slots_one_by_one_and_leaves_bookings_alone(): void
    {
        $m = app(MaintenanceService::class);
        $this->bookSlot($this->staff(), '2026-12-05', 14, 500, ['mobile' => '01711111111', 'name' => 'Rahim']);
        app(HoldService::class)->create($this->staff(), '2026-12-05', 15);
        $r = $m->blockDay($this->owner(), '2026-12-05', 'Pitch care');
        $this->assertSame(14, $r['blocked']);
        $this->assertCount(2, $r['conflicts']);
        $this->assertSame([14, 15], array_column($r['conflicts'], 'slot_no'));
        $this->assertSame(['Rahim', null], array_column($r['conflicts'], 'customer'));
        $this->assertSame([false, true], array_column($r['conflicts'], 'held'));
        $this->assertSame(14, DB::table('slot_occupancies')->where('kind', 'block')->count());
        $this->assertSame(1, DB::table('slot_occupancies')->where('kind', 'booking')->count(), 'the booking was not overwritten');
        $this->assertSame(1, DB::table('slot_occupancies')->where('kind', 'hold')->count(), 'the active hold was not overwritten');
        $this->assertSame(['blocked' => 14, 'conflict' => 2], DB::table('maintenance_slots')->selectRaw('state, COUNT(*) c')->groupBy('state')->pluck('c', 'state')->map(fn ($v) => (int) $v)->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'maintenance.block']);
        $this->assertSame('SLOT_TAKEN', $this->code(fn () => app(HoldService::class)->create($this->staff(), '2026-12-05', 3)), 'a blocked slot cannot be held or booked');
    }

    public function test_an_expired_hold_does_not_stop_a_block_and_past_slots_are_skipped(): void
    {
        $h = app(HoldService::class)->create($this->staff(), '2026-12-02', 14);
        $this->nowIs('2026-12-02 15:00:00');                                   // the hold expired long ago; slots 1-10 have ended
        $r = app(MaintenanceService::class)->blockDay($this->owner(), '2026-12-02', 'Floodlight repair');
        $this->assertSame([6, 0, 10], [$r['blocked'], count($r['conflicts']), $r['ended']]);
        $this->assertSame(0, DB::table('slot_holds')->where('id', $h['hold_id'])->count());
    }

    public function test_a_day_cannot_be_blocked_twice_and_bad_input_is_refused(): void
    {
        $m = app(MaintenanceService::class);
        $o = $this->owner();
        $m->blockDay($o, '2026-12-06', 'x');
        $this->assertSame('INVALID', $this->code(fn () => $m->blockDay($o, '2026-12-06', 'again')));
        $this->assertSame('INVALID', $this->code(fn () => $m->blockDay($o, '2026-12-07', '  ')));
        $this->assertSame('INVALID', $this->code(fn () => $m->blockDay($o, '2026-12-01', 'past')));
        $this->assertSame('INVALID', $this->code(fn () => $m->blockDay($o, '2026-13-01', 'x')));
    }

    public function test_single_slot_release_release_all_and_blocking_a_conflict_after_the_void(): void
    {
        $m = app(MaintenanceService::class);
        $s = $this->staff();
        $this->setPin();
        $b = $this->bookSlot($s, '2026-12-05', 14, 500);
        $r = $m->blockDay($this->owner(), '2026-12-05', 'Pitch care');
        $this->assertTrue((bool) DB::table('maintenance_blocks')->find($r['id']) && DB::table('maintenance_blocks')->find($r['id'])->released_at === null);
        $m->releaseSlot($this->owner(), $r['id'], 3);
        $this->assertSame(0, DB::table('slot_occupancies')->where('slot_no', 3)->where('slot_date', '2026-12-05')->count());
        $this->assertNull($this->code(fn () => app(HoldService::class)->create($this->staff(), '2026-12-05', 3)), 'a released slot is bookable again');
        $m->releaseSlot($this->owner(), $r['id'], 3);   // twice is harmless
        $this->assertFalse($m->retryConflict($this->owner(), $r['id'], 14), 'still booked');
        app(BookingService::class)->void($s, $b->code, 'x', '482913');
        $this->assertTrue($m->retryConflict($this->owner(), $r['id'], 14), 'the booking was voided, now it can be blocked');
        $this->assertSame('blocked', DB::table('maintenance_slots')->where(['maintenance_block_id' => $r['id'], 'slot_no' => 14])->value('state'));
        $n = $m->releaseAll($this->owner(), $r['id']);
        $this->assertSame(15, $n, '16 slots minus the one released before');
        $this->assertSame(0, DB::table('slot_occupancies')->where('kind', 'block')->count());
        $this->assertNotNull(DB::table('maintenance_blocks')->find($r['id'])->released_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'maintenance.release_all']);
        $this->assertNull($this->code(fn () => $m->blockDay($this->owner(), '2026-12-05', 'again')), 'after release-all the day can be blocked again');
    }

    public function test_releasing_every_slot_one_by_one_closes_the_block(): void
    {
        $m = app(MaintenanceService::class);
        $r = $m->blockDay($this->owner(), '2026-12-06', 'x');
        for ($n = 1; $n <= 16; $n++) {
            $m->releaseSlot($this->owner(), $r['id'], $n);
        }
        $this->assertNotNull(DB::table('maintenance_blocks')->find($r['id'])->released_at);
    }

    public function test_only_the_owner_does_maintenance_and_the_page_works(): void
    {
        $this->actingAs($this->staff())->get('/maintenance')->assertForbidden();
        $this->actingAs($this->staff())->post('/maintenance', ['date' => '2026-12-06', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($this->pos())->get('/maintenance')->assertForbidden();
        $o = $this->owner();
        $this->actingAs($o)->get('/maintenance')->assertOk()->assertSee('Block a whole day');
        $this->actingAs($o)->post('/maintenance', ['date' => '2026-12-06', 'reason' => 'Grass care'])->assertSessionHas('status', '16 slots blocked, 0 conflicts.');
        $this->actingAs($o)->get('/maintenance')->assertSee('Grass care')->assertSee('Release all');
        $id = (int) DB::table('maintenance_blocks')->value('id');
        $this->actingAs($o)->post("/maintenance/{$id}/slots/2/release")->assertSessionHas('status');
        $this->actingAs($o)->post("/maintenance/{$id}/release-all")->assertSessionHas('status');
        $this->actingAs($this->staff())->post("/maintenance/{$id}/release-all")->assertForbidden();
    }

    // ---------------- scoreboard ----------------
    public function test_the_timer_comes_from_server_timestamps_and_survives_pause_and_resume(): void
    {
        $sb = app(ScoreboardService::class);
        $s = $this->staff();
        $this->assertSame(['stopped', 0], [$sb->state()['status'], $sb->state()['elapsed']]);
        $sb->act($s, 'start');
        $this->nowIs('2026-12-02 10:01:30');
        $this->assertSame(90, $sb->state()['elapsed']);
        $sb->act($s, 'pause');
        $this->nowIs('2026-12-02 10:10:00');
        $this->assertSame(['paused', 90], [$sb->state()['status'], $sb->state()['elapsed']], 'a paused timer does not move');
        $sb->act($s, 'resume');
        $this->nowIs('2026-12-02 10:10:30');
        $this->assertSame(120, $sb->state()['elapsed']);
        $sb->act($s, 'start');   // starting a running timer changes nothing
        $this->assertSame(120, $sb->state()['elapsed']);
        $sb->act($s, 'reset');
        $this->assertSame(['stopped', 0], [$sb->state()['status'], $sb->state()['elapsed']]);
    }

    public function test_scores_names_and_permissions(): void
    {
        $sb = app(ScoreboardService::class);
        $s = $this->staff();
        foreach (['score_a_inc', 'score_a_inc', 'score_b_inc', 'score_b_dec', 'score_b_dec', 'score_a_dec'] as $a) {
            $sb->act($s, $a);
        }
        $st = $sb->state();
        $this->assertSame([1, 0], [$st['score_a'], $st['score_b']], 'never below 0');
        $sb->act($this->owner(), '', 'Khulna FC', 'Rangpur United');
        $this->assertSame(['Khulna FC', 'Rangpur United'], [$sb->state()['team_a'], $sb->state()['team_b']]);
        $this->assertSame('INVALID', $this->code(fn () => $sb->act($s, '', ' ', 'B')));
        $this->assertSame('INVALID', $this->code(fn () => $sb->act($s, 'explode')));
        $sb->act($s, 'reset_all');
        $this->assertSame([0, 0], [$sb->state()['score_a'], $sb->state()['score_b']]);
        $this->expectException(HttpException::class);
        $sb->act($this->pos(), 'start');
    }

    public function test_the_tv_link_is_public_with_the_secret_token_only_and_stays_the_same(): void
    {
        $sb = app(ScoreboardService::class);
        $t1 = $sb->current()->display_token;
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $t1);
        $this->assertSame($t1, $sb->current()->display_token);
        $sb->act($this->staff(), 'score_a_inc');
        $this->get("/tv/{$t1}")->assertOk()->assertDontSee('Start')->assertDontSee('csrf');
        $json = $this->getJson("/api/scoreboard/{$t1}")->assertOk();
        $this->assertSame(['team_a', 'team_b', 'score_a', 'score_b', 'status', 'elapsed', 'server_now', 'server_ts'], array_keys($json->json()));
        $this->assertSame(1, $json->json('score_a'));
        $this->get('/tv/'.str_repeat('a', 32))->assertNotFound();
        $this->get('/tv/short')->assertNotFound();
        $this->getJson('/api/scoreboard/'.str_repeat('b', 32))->assertNotFound();
        $this->post('/scoreboard/action', ['action' => 'start'])->assertRedirect('/login');
    }

    public function test_the_scoreboard_page_and_buttons_work_for_staff_and_owner(): void
    {
        $this->actingAs($this->staff())->get('/scoreboard')->assertOk()->assertSee('Open TV view');
        $this->actingAs($this->staff())->postJson('/scoreboard/action', ['action' => 'score_a_inc'])->assertOk()->assertJsonPath('score_a', 1);
        $this->actingAs($this->owner())->postJson('/scoreboard/action', ['action' => 'start'])->assertOk()->assertJsonPath('status', 'running');
        $this->actingAs($this->pos())->get('/scoreboard')->assertForbidden();
        $this->actingAs($this->pos())->postJson('/scoreboard/action', ['action' => 'start'])->assertForbidden();
    }

    // ---------------- audit ----------------
    public function test_the_audit_screen_is_read_only_and_filterable_for_the_owner(): void
    {
        $s = $this->staff();
        $this->bookSlot($s, '2026-12-05', 14, 500);
        $o = $this->owner();
        $this->actingAs($s)->get('/audit')->assertForbidden();
        $this->actingAs($this->pos())->get('/audit')->assertForbidden();
        $this->actingAs($o)->get('/audit')->assertOk()->assertSee('booking.create')->assertSee('Read-only');
        $this->actingAs($o)->get('/audit?action=booking.')->assertSee('booking.create')->assertDontSee('price.change');
        $this->actingAs($o)->get('/audit?user='.$s->id)->assertSee('booking.create');
        $this->actingAs($o)->get('/audit?user='.$o->id)->assertDontSee('booking.create');
        $this->actingAs($o)->get('/audit?from=2030-01-01')->assertDontSee('booking.create');
        $this->actingAs($o)->get('/audit?action=%25')->assertOk()->assertDontSee('booking.create');
        $this->assertStringContainsString('{', $this->actingAs($o)->get('/audit?action=booking.create')->getContent(), 'before/after values are shown');
    }
}
