<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** Owner, Staff and the shop operator can each set their OWN profile picture; it shows only inside the staff area. */
class ProfileTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->root = sys_get_temp_dir().'/kt-avatar-'.bin2hex(random_bytes(4));
        mkdir($this->root, 0755, true);
        config(['feed.root' => $this->root]);
    }

    protected function tearDown(): void
    {
        $this->rrm($this->root);
        parent::tearDown();
    }

    private function rrm(string $d): void
    {
        foreach (glob($d.'/{,.}*', GLOB_BRACE) ?: [] as $f) {
            if (in_array(basename($f), ['.', '..'], true)) {
                continue;
            }
            is_dir($f) ? $this->rrm($f) : @unlink($f);
        }
        @rmdir($d);
    }

    private function files(): array
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS));
        $out = [];
        foreach ($it as $f) {
            $out[] = str_replace('\\', '/', substr($f->getPathname(), strlen($this->root) + 1));
        }

        return $out;
    }

    public function test_everybody_who_is_logged_in_can_open_their_profile_and_guests_cannot(): void
    {
        $this->get('/profile')->assertRedirect('/login');
        foreach ([$this->owner(), $this->staff(), $this->pos()] as $u) {
            $this->actingAs($u)->get('/profile')->assertOk()->assertSee('Your profile')->assertSee('Choose a photo')->assertSee($u->name);
        }
    }

    public function test_a_picture_is_saved_as_a_small_square_under_a_random_name_and_shown_in_the_menus(): void
    {
        $s = $this->staff(['name' => 'Rahim Uddin']);
        $this->actingAs($s)->post('/profile/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 900, 500)])->assertRedirect('/profile')->assertSessionHas('status');
        $path = $s->fresh()->avatar_path;
        $this->assertMatchesRegularExpression('#^avatars/\d{4}/\d{2}/[0-9a-f]{32}\.jpg$#', $path);
        $this->assertSame([$path], $this->files());
        [$w, $h] = getimagesize($this->root.'/'.$path);
        $this->assertSame($w, $h, 'cut to a square');
        $this->assertLessThanOrEqual(480, $w);
        $html = $this->actingAs($s->fresh())->get('/dashboard')->assertOk()->getContent();
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'uploads/'.$path), 'sidebar, top bar and phone menu show the picture');
        $this->assertDatabaseHas('audit_logs', ['action' => 'profile.photo_set', 'user_id' => $s->id]);
    }

    public function test_without_a_picture_the_initials_show(): void
    {
        $s = $this->staff(['name' => 'Rahim Uddin']);
        $html = $this->actingAs($s)->get('/dashboard')->getContent();
        $this->assertStringContainsString('>RU</span>', $html);
        $this->assertStringNotContainsString('<img src="'.url('uploads/avatars'), $html);
    }

    public function test_a_new_picture_replaces_the_old_file_and_removing_deletes_it(): void
    {
        $s = $this->staff();
        $this->actingAs($s)->post('/profile/photo', ['photo' => UploadedFile::fake()->image('a.jpg', 300, 300)]);
        $first = $s->fresh()->avatar_path;
        $this->actingAs($s)->post('/profile/photo', ['photo' => UploadedFile::fake()->image('b.png', 300, 300)]);
        $second = $s->fresh()->avatar_path;
        $this->assertNotSame($first, $second);
        $this->assertSame([$second], $this->files(), 'the old file is gone');
        $this->actingAs($s)->post('/profile/photo/remove')->assertRedirect('/profile');
        $this->assertNull($s->fresh()->avatar_path);
        $this->assertSame([], $this->files());
        $this->assertDatabaseHas('audit_logs', ['action' => 'profile.photo_removed', 'user_id' => $s->id]);
        $this->actingAs($s)->post('/profile/photo/remove')->assertRedirect('/profile');   // nothing to remove: harmless
    }

    public function test_only_real_pictures_are_accepted(): void
    {
        $s = $this->staff();
        $bad = [
            UploadedFile::fake()->createWithContent('shell.jpg', "<?php system(\$_GET['c']); ?>"),
            UploadedFile::fake()->createWithContent('a.png', 'just text'),
            UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->image('a.gif', 50, 50),
            UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg'),
        ];
        foreach ($bad as $f) {
            $this->actingAs($s)->post('/profile/photo', ['photo' => $f])->assertSessionHasErrors('photo');
        }
        $this->actingAs($s)->post('/profile/photo', [])->assertSessionHasErrors('photo');
        $this->assertNull($s->fresh()->avatar_path);
        $this->assertSame([], $this->files());
    }

    public function test_nobody_can_change_somebody_elses_picture_and_guests_cannot_upload(): void
    {
        $o = $this->owner();
        $s = $this->staff();
        $this->actingAs($s)->post('/profile/photo', ['photo' => UploadedFile::fake()->image('a.jpg', 200, 200), 'user_id' => $o->id, 'id' => $o->id]);
        $this->assertNull($o->fresh()->avatar_path, 'a posted user id is ignored: only your own picture can be set');
        $this->assertNotNull($s->fresh()->avatar_path);
        auth()->logout();
        $this->post('/profile/photo', ['photo' => UploadedFile::fake()->image('a.jpg', 50, 50)])->assertRedirect('/login');
        $this->post('/profile/photo/remove')->assertRedirect('/login');
    }

    public function test_a_picture_that_a_person_still_uses_is_never_swept_as_an_orphan(): void
    {
        $s = $this->staff();
        $this->actingAs($s)->post('/profile/photo', ['photo' => UploadedFile::fake()->image('a.jpg', 200, 200)]);
        $path = $s->fresh()->avatar_path;
        touch($this->root.'/'.$path, time() - 3 * 86400);
        $strayDir = $this->root.'/avatars/2020/01';
        mkdir($strayDir, 0755, true);
        $stray = $strayDir.'/'.str_repeat('a', 32).'.jpg';
        file_put_contents($stray, 'x');
        touch($stray, time() - 3 * 86400);
        $known = DB::table('users')->whereNotNull('avatar_path')->pluck('avatar_path')->all();
        $this->assertSame(1, app(\App\Services\Feed\FeedImages::class)->sweepOrphans($known));
        $this->assertFileExists($this->root.'/'.$path);
        $this->assertFileDoesNotExist($stray);
    }

    public function test_the_staff_link_is_at_the_very_bottom_of_the_public_site(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $top = substr($html, 0, strpos($html, 'class="public-main"'));
        $this->assertStringNotContainsString('Staff login', $top, 'not in the top bar where customers look');
        $foot = substr($html, strpos($html, 'class="public-foot"'));
        $this->assertStringContainsString('Staff login', $foot);
        $this->assertStringContainsString('class="public-staff"', $foot);
        $in = $this->actingAs($this->staff())->get('/')->getContent();
        $this->assertStringContainsString('Staff workspace', substr($in, strpos($in, 'class="public-foot"')));
        foreach (['/feed', '/store', '/live'] as $page) {
            $p = $this->get($page)->assertOk()->getContent();
            $this->assertStringNotContainsString('Staff login', substr($p, 0, strpos($p, 'class="public-foot"')), "$page keeps it out of the top");
        }
    }
}
