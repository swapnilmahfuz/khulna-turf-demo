<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Services\Booking\BookingService;
use App\Services\Public\LiveService;
use App\Services\Streaming\BroadcastService;
use App\Services\Streaming\DeviceService;
use App\Services\Streaming\StreamProvider;
use App\Services\Streaming\WatchViewer;
use App\Services\Streaming\YouTubeProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\Fixtures;
use Tests\Support\FakeStreamProvider;
use Tests\TestCase;

class StreamingTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private FakeStreamProvider $yt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->yt = new FakeStreamProvider;
        $this->app->instance(StreamProvider::class, $this->yt);
        Cache::flush();
        $this->nowIs('2026-12-05 19:30:00'); // start of slot 14
    }

    private function connect(): void
    {
        DB::table('youtube_connections')->insert(['turf_id' => $this->turf()->id, 'channel_id' => 'UC1', 'channel_title' => 'Ch', 'refresh_token' => Crypt::encryptString('r'), 'stream_id' => 'stream-1', 'connected_by' => $this->owner()->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function settings(array $a): void
    {
        DB::table('streaming_settings')->where('turf_id', $this->turf()->id)->update($a);
    }

    private function tick(): array
    {
        return app(BroadcastService::class)->tick();
    }

    private function paidBooking(int $slot = 14, string $mobile = '01711111111'): Booking
    {
        return $this->bookSlot($this->staff(), '2026-12-05', $slot, 2600, ['mobile' => $mobile]);
    }

    // ---------------- Stream Box API ----------------
    public function test_the_device_api_needs_a_valid_token(): void
    {
        $this->getJson('/api/device/commands')->assertStatus(401);
        $this->getJson('/api/device/commands', ['Authorization' => 'Bearer nope'])->assertStatus(401);
        $this->postJson('/api/device/heartbeat', [], ['Authorization' => 'Bearer nope'])->assertStatus(401);
        $d = app(DeviceService::class)->create($this->owner(), 'Turf PC');
        $this->assertSame(hash('sha256', $d['token']), DB::table('stream_devices')->value('token_hash'));
        $this->assertStringNotContainsString($d['token'], json_encode(DB::table('stream_devices')->first()), 'the token itself is never stored');
        $this->assertStringNotContainsString($d['token'], json_encode(DB::table('audit_logs')->get()));
        $this->getJson('/api/device/commands', ['Authorization' => 'Bearer '.$d['token']])->assertOk()->assertExactJson(['commands' => []]);
    }

    public function test_the_camera_switch_queues_a_command_the_box_reads_once_and_a_heartbeat_finishes(): void
    {
        $devices = app(DeviceService::class);
        $d = $devices->create($this->owner(), 'Turf PC');
        $h = ['Authorization' => 'Bearer '.$d['token']];
        app(LiveService::class)->setCameraLive($this->owner(), true);
        app(LiveService::class)->setCameraLive($this->owner(), true); // no change, no second command
        $this->assertSame(1, DB::table('stream_device_commands')->count());
        $r = $this->getJson('/api/device/commands', $h)->assertOk()->json('commands');
        $this->assertSame('start_feed', $r[0]['command']);
        $this->getJson('/api/device/commands', $h)->assertExactJson(['commands' => []]);
        $this->assertSame('acked', DB::table('stream_device_commands')->value('status'));
        $this->postJson('/api/device/heartbeat', ['feed_running' => true, 'state' => 'live', 'bitrate_kbps' => 6000, 'speed' => 1.0, 'last_error' => null, 'evil' => 'x'], $h)->assertOk();
        $this->assertSame('done', DB::table('stream_device_commands')->value('status'));
        $st = json_decode(DB::table('stream_devices')->value('status'), true);
        $this->assertTrue($st['feed_running']);
        $this->assertArrayNotHasKey('evil', $st);
        // switching off supersedes anything unread
        app(LiveService::class)->setCameraLive($this->owner(), false);
        $this->assertSame('stop_feed', $this->getJson('/api/device/commands', $h)->json('commands.0.command'));
    }

    public function test_a_silent_box_shows_offline_and_a_new_token_kills_the_old_one(): void
    {
        $devices = app(DeviceService::class);
        $d = $devices->create($this->owner(), 'Turf PC');
        $this->assertFalse($devices->list()[0]['online'], 'never seen');
        $this->postJson('/api/device/heartbeat', ['feed_running' => false], ['Authorization' => 'Bearer '.$d['token']])->assertOk();
        $this->assertTrue($devices->list()[0]['online']);
        $this->nowIs('2026-12-05 19:32:00');
        $this->assertFalse($devices->list()[0]['online'], 'no heartbeat for more than 90 s');
        $new = $devices->rotate($this->owner(), $d['id']);
        $this->getJson('/api/device/commands', ['Authorization' => 'Bearer '.$d['token']])->assertStatus(401);
        $this->getJson('/api/device/commands', ['Authorization' => 'Bearer '.$new])->assertOk();
        $devices->deactivate($this->owner(), $d['id']);
        $this->getJson('/api/device/commands', ['Authorization' => 'Bearer '.$new])->assertStatus(401);
    }

    public function test_only_the_owner_manages_devices_and_youtube(): void
    {
        foreach ([$this->staff(), $this->pos()] as $u) {
            $this->actingAs($u)->post('/admin/live/devices', ['name' => 'x'])->assertForbidden();
            $this->actingAs($u)->get('/youtube/connect')->assertForbidden();
        }
        $this->actingAs($this->owner())->post('/admin/live/devices', ['name' => 'Turf PC'])->assertRedirect()->assertSessionHas('new_token');
        $this->actingAs($this->owner())->get('/admin/live')->assertOk()->assertSee('Turf PC')->assertSee('Offline');
    }

    // ---------------- YouTube connect ----------------
    public function test_connect_youtube_stores_the_token_encrypted_and_checks_the_state(): void
    {
        $o = $this->owner();
        $res = $this->actingAs($o)->get('/youtube/connect');
        $res->assertRedirectContains('https://accounts.example/auth');
        $state = session('youtube_oauth_state');
        $this->actingAs($o)->get('/youtube/callback?code=abc&state=wrong')->assertRedirect('/admin/live')->assertSessionHasErrors('youtube');
        $this->assertSame(0, DB::table('youtube_connections')->count());
        $this->actingAs($o)->withSession(['youtube_oauth_state' => $state])->get('/youtube/callback?code=bad&state='.$state)->assertSessionHasErrors('youtube');
        $this->actingAs($o)->withSession(['youtube_oauth_state' => $state])->get('/youtube/callback?code=abc&state='.$state)->assertRedirect('/admin/live')->assertSessionHas('status');
        $row = DB::table('youtube_connections')->first();
        $this->assertSame(['UC123', 'stream-1'], [$row->channel_id, $row->stream_id]);
        $this->assertNotSame('refresh-secret-123', $row->refresh_token);
        $this->assertSame('refresh-secret-123', Crypt::decryptString($row->refresh_token));
        $this->assertDatabaseHas('audit_logs', ['action' => 'youtube.connect']);
        $this->assertStringNotContainsString('refresh-secret', json_encode(DB::table('audit_logs')->get()));
        $this->actingAs($o)->get('/admin/live')->assertOk()->assertSee('Khulna Turf Channel')->assertDontSee('refresh-secret');
    }

    // ---------------- broadcasts ----------------
    public function test_nothing_happens_without_a_connection_or_with_the_camera_off(): void
    {
        $this->paidBooking();
        $this->assertSame(['ended' => 0, 'started' => 0, 'failed' => 0], $this->tick());
        $this->connect();
        $this->tick();
        $this->assertSame(0, DB::table('stream_broadcasts')->count(), 'camera is off');
        $this->assertSame([], $this->yt->calls);
    }

    public function test_a_booked_slot_gets_one_broadcast_that_ends_private_at_the_slot_end(): void
    {
        $this->connect();
        $this->settings(['camera_live' => true]);
        $b = $this->paidBooking();
        $this->assertSame(['ended' => 0, 'started' => 1, 'failed' => 0], $this->tick());
        $row = DB::table('stream_broadcasts')->first();
        $this->assertSame(['booking', $b->id, 14, 'live', 'unlisted'], [$row->type, $row->booking_id, $row->slot_no, $row->state, $row->privacy]);
        $this->assertSame('2026-12-05 19:30:00', $row->opens_at);
        $this->assertSame('2026-12-05 21:00:00', $row->closes_at);
        $this->assertStringNotContainsString('Rahim', json_encode($this->yt->calls), 'no customer name goes to YouTube');
        $this->tick();
        $this->tick();
        $this->assertSame(1, DB::table('stream_broadcasts')->count(), 'one broadcast per slot');
        $this->assertCount(1, $this->yt->names('create'));
        $this->nowIs('2026-12-05 20:59:59');
        $this->tick();
        $this->assertSame('live', DB::table('stream_broadcasts')->value('state'));
        $this->nowIs('2026-12-05 21:00:00');
        $r = $this->tick();
        $this->assertSame(1, $r['ended']);
        $this->assertSame(['ended', 'private'], [DB::table('stream_broadcasts')->value('state'), DB::table('stream_broadcasts')->value('privacy')]);
        $this->assertSame($this->yt->names('create'), $this->yt->names('end'));
        $this->assertSame(1, DB::table('stream_broadcasts')->count(), 'slot 15 is free and public live is off: no broadcast');
    }

    public function test_a_youtube_failure_is_kept_and_retried_every_minute(): void
    {
        $this->connect();
        $this->settings(['camera_live' => true]);
        $this->paidBooking();
        $this->yt->fail = 'live';
        $this->assertSame(1, $this->tick()['failed']);
        $row = DB::table('stream_broadcasts')->first();
        $this->assertSame('failed', $row->state);
        $this->assertStringContainsString('YouTube live failed', $row->last_error);
        $this->nowIs('2026-12-05 19:31:00');
        $this->assertSame(1, $this->tick()['started']);
        $row = DB::table('stream_broadcasts')->first();
        $this->assertSame(['live', null], [$row->state, $row->last_error]);
        $this->assertCount(1, $this->yt->names('create'), 'the same YouTube broadcast is retried, not duplicated');
        $this->assertSame(1, DB::table('stream_broadcasts')->count());
    }

    public function test_a_failed_end_is_retried_until_it_works(): void
    {
        $this->connect();
        $this->settings(['camera_live' => true]);
        $this->paidBooking();
        $this->tick();
        $this->nowIs('2026-12-05 21:00:00');
        $this->yt->fail = 'end';
        $this->assertSame(1, $this->tick()['failed']);
        $this->assertSame('live', DB::table('stream_broadcasts')->value('state'), 'still open, error kept');
        $this->assertNotNull(DB::table('stream_broadcasts')->value('last_error'));
        $this->nowIs('2026-12-05 21:01:00');
        $this->assertSame(1, $this->tick()['ended']);
        $this->assertSame('ended', DB::table('stream_broadcasts')->value('state'));
    }

    public function test_free_slots_get_a_public_broadcast_only_when_the_owner_allows_it(): void
    {
        $this->connect();
        $this->settings(['camera_live' => true]);
        $this->tick();
        $this->assertSame(0, DB::table('stream_broadcasts')->count());
        $this->settings(['public_live_enabled' => true]);
        $this->tick();
        $this->assertSame(['public', null, 'live'], [DB::table('stream_broadcasts')->value('type'), DB::table('stream_broadcasts')->value('booking_id'), DB::table('stream_broadcasts')->value('state')]);
        $this->settings(['public_live_enabled' => false]);
        $this->tick();
        $this->assertSame('ended', DB::table('stream_broadcasts')->value('state'), 'switching public live off ends it');
    }

    public function test_a_booking_made_during_a_public_broadcast_replaces_it_and_a_void_ends_the_booking_one(): void
    {
        $this->connect();
        $this->settings(['camera_live' => true, 'public_live_enabled' => true]);
        $this->tick();
        $public = DB::table('stream_broadcasts')->first();
        $b = $this->paidBooking();
        $this->tick();
        $rows = DB::table('stream_broadcasts')->orderBy('id')->get();
        $this->assertSame(['ended', 'public'], [$rows[0]->state, $rows[0]->type]);
        $this->assertSame(['live', 'booking'], [$rows[1]->state, $rows[1]->type]);
        $this->assertContains($public->youtube_broadcast_id, $this->yt->names('end'));
        $this->setPin();
        app(BookingService::class)->void($this->owner(), $b->code, 'test', '482913', null);
        $this->tick();
        $rows = DB::table('stream_broadcasts')->orderBy('id')->get();
        $this->assertSame('ended', $rows[1]->state, 'a voided booking loses its video at once');
        $this->assertSame(['live', 'public'], [$rows[2]->state, $rows[2]->type], 'the free slot goes public again');
    }

    // ---------------- watch ----------------
    public function test_watch_login_checks_the_password_locks_after_five_wrong_tries_and_logs_everything(): void
    {
        $b = $this->paidBooking();
        $w = DB::table('watch_credentials')->first();
        $pw = Crypt::decryptString($w->password_encrypted);
        $bad = $pw === '000000' ? '111111' : '000000';
        $this->post('/watch', ['watch_id' => $w->watch_id, 'password' => $bad])->assertSessionHasErrors('watch');
        $this->post('/watch', ['watch_id' => 'KT999999', 'password' => $bad])->assertSessionHasErrors('watch');
        $this->post('/watch', ['watch_id' => $w->watch_id, 'password' => $pw])->assertRedirect('/watch/session');
        $this->get('/watch/session')->assertOk();
        $this->assertSame([1, 1, 1], [DB::table('watch_logins')->where('success', 1)->count(), DB::table('watch_logins')->where('success', 0)->whereNotNull('watch_credential_id')->count(), DB::table('watch_logins')->whereNull('watch_credential_id')->count()]);
        // lock: 5 wrong tries, then even the right password is refused
        $this->flushSession();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/watch', ['watch_id' => $w->watch_id, 'password' => $bad])->assertSessionHasErrors('watch');
        }
        $this->post('/watch', ['watch_id' => $w->watch_id, 'password' => $pw])->assertSessionHasErrors('watch');
        $this->assertNull(session('watch_credential_id'));
        $this->assertStringContainsString('Too many', session('errors')->first('watch'));
        $this->assertNotNull($b);
    }

    public function test_the_window_and_the_video_of_a_viewer_belong_to_their_own_slot(): void
    {
        $this->connect();
        $this->settings(['camera_live' => true]);
        $this->nowIs('2026-12-05 18:00:00');
        $a = $this->paidBooking(14, '01711111111');
        $other = $this->paidBooking(15, '01722222222');
        $ca = DB::table('watch_credentials')->where('booking_id', $a->id)->value('id');
        $cb = DB::table('watch_credentials')->where('booking_id', $other->id)->value('id');
        $v = app(WatchViewer::class);
        $s = $v->status($ca);
        $this->assertSame('waiting', $s['state']);
        $this->assertSame('Your session starts at 7:30 pm on 5 Dec.', $s['message']);
        $this->nowIs('2026-12-05 19:25:00');
        $this->assertSame('starting', $v->status($ca)['state'], 'inside the 10 minute window, video not on yet');
        $this->nowIs('2026-12-05 19:30:00');
        $this->tick();
        $live = $v->status($ca);
        $this->assertSame('live', $live['state']);
        $vid = DB::table('stream_broadcasts')->where('booking_id', $a->id)->value('youtube_broadcast_id');
        $this->assertStringContainsString("/embed/{$vid}?", $live['embed']);
        $this->assertSame('waiting', $v->status($cb)['state'] === 'starting' ? 'waiting' : $v->status($cb)['state'], 'viewer B (next slot) is not given A\'s video');
        $this->assertArrayNotHasKey('embed', $v->status($cb));
        $this->nowIs('2026-12-05 21:00:00');
        $this->tick();
        $this->assertSame('ended', $v->status($ca)['state']);
        $this->assertSame('live', $v->status($cb)['state']);
        $this->assertStringNotContainsString($vid, $v->status($cb)['embed']);
    }

    public function test_a_void_revokes_the_watch_page_at_once_and_nothing_private_leaks(): void
    {
        $this->connect();
        $this->settings(['camera_live' => true]);
        $b = $this->paidBooking();
        $this->tick();
        $w = DB::table('watch_credentials')->first();
        $this->post('/watch', ['watch_id' => $w->watch_id, 'password' => Crypt::decryptString($w->password_encrypted)])->assertRedirect('/watch/session');
        $body = $this->getJson('/api/watch/status')->assertOk()->json();
        $this->assertSame('live', $body['state']);
        $txt = json_encode($body).$this->get('/watch/session')->getContent();
        foreach (['Rahim', '01711111111', $b->code, '2600'] as $secret) {
            $this->assertStringNotContainsString($secret, $txt);
        }
        $this->setPin();
        app(BookingService::class)->void($this->owner(), $b->code, 'test', '482913', null);
        $this->getJson('/api/watch/status')->assertOk()->assertJsonPath('state', 'invalid');
        $this->get('/watch/session')->assertOk()->assertSee('no longer valid');
        $this->get('/watch/session')->assertRedirect('/watch');
    }

    public function test_watch_status_needs_the_watch_login(): void
    {
        $this->getJson('/api/watch/status')->assertStatus(401);
        $this->get('/watch/session')->assertRedirect('/watch');
        $this->get('/watch')->assertOk()->assertSee('Watch ID');
    }

    // ---------------- public live ----------------
    public function test_the_public_never_sees_a_booked_slot_and_sees_a_free_slot_only_when_allowed(): void
    {
        $this->connect();
        $this->settings(['camera_live' => true, 'public_live_enabled' => true]);
        $live = app(LiveService::class);
        $this->paidBooking();
        $this->tick();
        $this->assertSame(['live' => false, 'embed' => null], $live->publicState(), 'a private match is not shown');
        $this->getJson('/api/live')->assertOk()->assertJson(['live' => false]);
        $this->nowIs('2026-12-05 21:00:00');
        $this->tick();
        $s = $live->publicState();
        $this->assertTrue($s['live']);
        $vid = DB::table('stream_broadcasts')->where('type', 'public')->value('youtube_broadcast_id');
        $this->assertStringContainsString($vid, $s['embed']);
        $this->settings(['public_live_enabled' => false]);
        $this->assertFalse($live->publicState()['live']);
    }

    // ---------------- YouTube request shapes ----------------
    public function test_the_youtube_requests_have_the_agreed_shape(): void
    {
        config(['streaming.google.client_id' => 'cid', 'streaming.google.client_secret' => 'sec']);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'AT']),
            'www.googleapis.com/youtube/v3/liveBroadcasts?part=snippet*' => Http::response(['id' => 'VID12345678']),
            'www.googleapis.com/youtube/v3/liveBroadcasts/bind*' => Http::response(['id' => 'VID12345678']),
            'www.googleapis.com/youtube/v3/liveBroadcasts/transition*' => Http::response(['id' => 'VID12345678']),
            'www.googleapis.com/youtube/v3/liveBroadcasts?part=status' => Http::response(['id' => 'VID12345678']),
            'www.googleapis.com/youtube/v3/liveStreams*' => Http::response(['id' => 'STREAM1']),
        ]);
        $p = new YouTubeProvider;
        $this->assertTrue($p->configured());
        $this->assertStringContainsString('access_type=offline', $p->authUrl('st', 'https://x.test/youtube/callback'));
        $this->assertSame('STREAM1', $p->ensureStream('RT', null));
        $this->assertSame('keep', $p->ensureStream('RT', 'keep'));
        $this->assertSame('VID12345678', $p->createBroadcast('RT', 'Khulna Turf', '2026-12-05T13:30:00Z', 'STREAM1'));
        $p->goLive('RT', 'VID12345678');
        $p->end('RT', 'VID12345678');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'liveBroadcasts?part=snippet,status') && $r['status']['privacyStatus'] === 'unlisted' && $r['contentDetails']['enableEmbed'] === true && $r->hasHeader('Authorization', 'Bearer AT'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'bind') && str_contains($r->url(), 'streamId=STREAM1'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'broadcastStatus=live'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'broadcastStatus=complete'));
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r['status']['privacyStatus'] === 'private');
    }

    public function test_the_tick_is_on_the_every_minute_schedule(): void
    {
        $this->artisan('streams:tick')->assertSuccessful();
        $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode('|');
        $this->assertStringContainsString('streams:tick', $events);
        $this->assertNotNull(Str::of($events));
    }
}
