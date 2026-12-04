<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Services\Feed\FeedImages;
use App\Services\Feed\FeedService;
use App\Services\Public\NewsService;
use App\Support\Preflight;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class FeedTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->root = sys_get_temp_dir().'/kt-feed-'.bin2hex(random_bytes(4));
        mkdir($this->root);
        config(['feed.root' => $this->root]);
        $this->nowIs('2026-12-02 10:00:00');
    }

    protected function tearDown(): void
    {
        shell_exec('rm -rf '.escapeshellarg($this->root));
        parent::tearDown();
    }

    private function img(string $name = 'a.jpg', int $w = 800, int $h = 600): UploadedFile
    {
        return UploadedFile::fake()->image($name, $w, $h);
    }

    private function files(): array
    {
        $out = [];
        if (is_dir($this->root.'/feed')) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root.'/feed', \FilesystemIterator::SKIP_DOTS)) as $f) {
                $out[] = $f->getPathname();
            }
        }

        return $out;
    }

    private function purgeAt(string $time): array
    {
        $this->nowIs($time);

        return app(FeedService::class)->purgeExpired();
    }

    // ---------------- stories: 24 hours ----------------

    public function test_a_story_shows_for_24_hours_then_the_record_and_the_file_are_gone_for_good(): void
    {
        $o = $this->owner();
        $id = app(FeedService::class)->addStory($o, $this->img());
        $s = DB::table('feed_stories')->first();
        $this->assertSame('2026-12-03 10:00:00', $s->expires_at);
        $this->assertCount(1, $this->files());
        $this->assertMatchesRegularExpression('#^feed/2026/12/[0-9a-f]{32}\.jpg$#', $s->image_path);
        $this->get('/feed')->assertOk()->assertSee('pub-story', false)->assertSee('uploads/'.$s->image_path, false);
        $this->assertSame([0, 0, 0, 0], array_values($this->purgeAt('2026-12-03 09:59:59')), 'not yet');
        $this->assertCount(1, $this->files());
        $r = $this->purgeAt('2026-12-03 10:00:00');
        $this->assertSame(1, $r['stories']);
        $this->assertSame([0, []], [DB::table('feed_stories')->count(), $this->files()], 'the record and the file are deleted for good');
        $this->get('/feed')->assertDontSee('pub-story', false);
        $log = DB::table('audit_logs')->where('action', 'feed.story_expired')->first();
        $this->assertSame($id, (int) $log->subject_id);
        $this->assertNull($log->user_id, 'done by the clock, not by a person');
    }

    public function test_an_expired_story_is_hidden_even_before_the_clean_up_runs(): void
    {
        app(FeedService::class)->addStory($this->owner(), $this->img());
        $this->nowIs('2026-12-03 10:30:00');
        $this->get('/feed')->assertDontSee('pub-story', false);
        $this->assertSame([], app(FeedService::class)->activeStories());
    }

    public function test_the_owner_can_delete_a_story_early_and_a_missing_file_does_not_block_the_clean_up(): void
    {
        $f = app(FeedService::class);
        $a = $f->addStory($this->owner(), $this->img('1.jpg'));
        $b = $f->addStory($this->owner(), $this->img('2.jpg'));
        $f->deleteStory($this->owner(), $a);
        $this->assertSame([1, 1], [DB::table('feed_stories')->count(), count($this->files())]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'feed.story_delete', 'subject_id' => $a]);
        unlink($this->root.'/'.DB::table('feed_stories')->where('id', $b)->value('image_path'));   // the file vanished by hand
        $this->assertSame(1, $this->purgeAt('2026-12-04 00:00:00')['stories']);
        $this->assertSame(0, DB::table('feed_stories')->count());
    }

    // ---------------- news: 15 days, Keep ----------------

    public function test_news_is_deleted_after_15_days_with_its_picture_unless_kept(): void
    {
        $o = $this->owner();
        $n = app(NewsService::class);
        $a = $n->create($o, ['title' => 'Fades', 'body' => 'Text'], $this->img());
        $b = $n->create($o, ['title' => 'Stays', 'body' => 'Text'], $this->img(), true);
        $c = $n->create($o, ['title' => 'Hidden but old', 'body' => 'Text']);
        $n->setPublished($o, $c, false);
        $this->assertSame(['2026-12-17 10:00:00', null, '2026-12-17 10:00:00'], [DB::table('news_posts')->where('id', $a)->value('expires_at'), DB::table('news_posts')->where('id', $b)->value('expires_at'), DB::table('news_posts')->where('id', $c)->value('expires_at')]);
        $this->assertCount(2, $this->files());
        $this->assertSame(0, $this->purgeAt('2026-12-17 09:59:59')['news']);
        $this->assertSame(3, DB::table('news_posts')->count());
        $this->assertSame(2, $this->purgeAt('2026-12-17 10:00:00')['news'], 'a hidden post is deleted too');
        $this->assertSame([[$b], 1], [DB::table('news_posts')->pluck('id')->map(fn ($i) => (int) $i)->all(), count($this->files())]);
        $this->assertSame(0, $this->purgeAt('2027-12-01 10:00:00')['news'], 'a kept post stays for years');
        $this->assertStringContainsString('Fades', json_encode(DB::table('audit_logs')->where('action', 'feed.news_expired')->get()), 'the audit log remembers what was deleted');
    }

    public function test_keep_and_untick_keep_and_old_posts_without_a_date(): void
    {
        $o = $this->owner();
        $n = app(NewsService::class);
        $a = $n->create($o, ['title' => 'Maybe', 'body' => 'Text']);
        $old = DB::table('news_posts')->insertGetId(['turf_id' => $this->turf()->id, 'title' => 'Phase 6 post', 'body' => 'Old', 'is_published' => true, 'published_at' => '2026-01-01 10:00:00', 'created_by' => $o->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->nowIs('2026-12-10 10:00:00');
        $n->setKeep($o, $a, true);
        $this->assertNull(DB::table('news_posts')->where('id', $a)->value('expires_at'));
        $this->nowIs('2026-12-20 10:00:00');
        $this->assertSame(0, app(FeedService::class)->purgeExpired()['news'], 'kept: not deleted although it is older than 15 days');
        $n->setKeep($o, $a, false);
        $this->assertSame('2027-01-04 10:00:00', DB::table('news_posts')->where('id', $a)->value('expires_at'), 'untick = 15 days from NOW, not from the first posting');
        $this->assertSame(0, app(FeedService::class)->purgeExpired()['news']);
        $this->assertTrue(DB::table('news_posts')->where('id', $old)->exists(), 'an old post with no date is never touched');
        $this->assertDatabaseHas('audit_logs', ['action' => 'news.keep']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'news.unkeep']);
        $this->nowIs('2027-01-04 10:00:00');
        $this->assertSame(1, app(FeedService::class)->purgeExpired()['news']);
        $this->assertSame([$old], DB::table('news_posts')->pluck('id')->map(fn ($i) => (int) $i)->all());
    }

    public function test_an_expired_post_is_hidden_from_the_public_even_before_the_clean_up_runs_and_the_picture_shows_before(): void
    {
        $o = $this->owner();
        app(NewsService::class)->create($o, ['title' => 'Soon gone', 'body' => 'Text'], $this->img());
        $path = DB::table('news_posts')->value('image_path');
        $this->get('/feed')->assertSee('Soon gone')->assertSee('uploads/'.$path, false);
        $this->nowIs('2026-12-17 10:00:01');
        $this->get('/feed')->assertDontSee('Soon gone');
    }

    public function test_replacing_a_picture_deletes_the_old_file_and_a_delete_now_removes_everything(): void
    {
        $o = $this->owner();
        $n = app(NewsService::class);
        $id = $n->create($o, ['title' => 'T', 'body' => 'B'], $this->img('one.jpg'));
        $first = DB::table('news_posts')->value('image_path');
        $n->update($o, $id, ['title' => 'T2', 'body' => 'B'], $this->img('two.jpg'));
        $second = DB::table('news_posts')->value('image_path');
        $this->assertNotSame($first, $second);
        $this->assertSame([$this->root.'/'.$second], $this->files(), 'only the new picture is on the hosting');
        $n->update($o, $id, ['title' => 'T3', 'body' => 'B'], null, true);
        $this->assertNull(DB::table('news_posts')->value('image_path'));
        $this->assertSame([], $this->files());
        $n->update($o, $id, ['title' => 'T4', 'body' => 'B'], $this->img('three.jpg'));
        $n->delete($o, $id);
        $this->assertSame([0, []], [DB::table('news_posts')->count(), $this->files()]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'news.delete']);
    }

    // ---------------- pictures: what is allowed in ----------------

    public function test_only_real_pictures_are_accepted_whatever_the_file_is_called(): void
    {
        $o = $this->owner();
        $f = app(FeedService::class);
        $php = UploadedFile::fake()->createWithContent('shell.jpg', "<?php system(\$_GET['c']); ?>");
        $text = UploadedFile::fake()->createWithContent('a.png', 'just text');
        $svg = UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $gif = UploadedFile::fake()->image('a.gif', 50, 50);
        foreach ([$php, $text, $svg, $gif] as $bad) {
            try {
                $f->addStory($o, $bad);
                $this->fail('accepted '.$bad->getClientOriginalName());
            } catch (BookingException $e) {
                $this->assertSame('INVALID', $e->errorCode);
            }
        }
        $this->assertSame([0, []], [DB::table('feed_stories')->count(), $this->files()]);
        // too big, and too many pixels
        try {
            $f->addStory($o, UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg'));
            $this->fail('big file accepted');
        } catch (BookingException) {
            $this->addToAssertionCount(1);
        }
        config(['feed.max_pixels' => 1000]);
        $this->expectException(BookingException::class);
        $f->addStory($o, $this->img('huge.jpg', 100, 100));
    }

    public function test_a_picture_is_saved_under_a_random_name_made_smaller_and_cleaned_of_hidden_code(): void
    {
        // a real JPEG with a PHP program hidden in its comment
        $im = imagecreatetruecolor(2400, 1200);
        ob_start();
        imagejpeg($im);
        $jpeg = ob_get_clean();
        $jpeg = substr($jpeg, 0, 2)."\xFF\xFE".pack('n', 2 + strlen('<?php evil(); ?>')).'<?php evil(); ?>'.substr($jpeg, 2);
        $file = UploadedFile::fake()->createWithContent('holiday photo (1).jpg', $jpeg);
        app(FeedService::class)->addStory($this->owner(), $file);
        $path = DB::table('feed_stories')->value('image_path');
        $this->assertStringNotContainsString('holiday', $path);
        $saved = file_get_contents($this->root.'/'.$path);
        $this->assertStringNotContainsString('<?php', $saved);
        $this->assertSame([1600, 800], array_slice(getimagesizefromstring($saved), 0, 2), 'made smaller, same shape');
        $this->assertSame('image/jpeg', getimagesizefromstring($saved)['mime']);
        // PNG and WebP come in and leave as JPEG
        app(FeedService::class)->addStory($this->owner(), UploadedFile::fake()->image('p.png', 300, 300));
        $this->assertStringEndsWith('.jpg', DB::table('feed_stories')->orderByDesc('id')->value('image_path'));
        $this->assertTrue(app(FeedImages::class)->delete('../../etc/passwd'), 'a strange path is ignored, never followed');
        $this->assertFileExists(base_path('public/uploads/.htaccess'));
        $this->assertStringContainsString('php', file_get_contents(base_path('public/uploads/.htaccess')));
    }

    public function test_a_failed_database_save_leaves_no_picture_behind(): void
    {
        $this->expectException(\Throwable::class);
        try {
            app(NewsService::class)->create($this->owner(), ['title' => '', 'body' => 'x'], $this->img());
        } finally {
            $this->assertSame([], $this->files());
        }
    }

    public function test_pictures_nobody_points_to_are_swept_after_a_day(): void
    {
        $f = app(FeedService::class);
        $f->addStory($this->owner(), $this->img());
        $dir = $this->root.'/feed/2026/12';
        file_put_contents($dir.'/'.str_repeat('a', 32).'.jpg', 'x');
        file_put_contents($dir.'/'.str_repeat('b', 32).'.jpg', 'x');
        touch($dir.'/'.str_repeat('a', 32).'.jpg', time() - 3 * 86400);
        $this->nowIs('2026-12-02 11:00:00');   // the first minute of an hour: the sweep runs
        $this->assertSame(1, $f->purgeExpired()['orphans']);
        $this->assertFileDoesNotExist($dir.'/'.str_repeat('a', 32).'.jpg');
        $this->assertFileExists($dir.'/'.str_repeat('b', 32).'.jpg', 'a fresh file may belong to an upload in progress');
        $this->assertCount(2, $this->files(), 'the story picture and the fresh file');
    }

    // ---------------- pages, roles, the clock ----------------

    public function test_the_feed_page_replaces_news_and_the_old_address_still_works(): void
    {
        $this->get('/news')->assertStatus(301)->assertRedirect('/feed');
        $this->get('/feed')->assertOk()->assertSee('FEED', false)->assertSee('Feed');
        $this->actingAs($this->owner())->get('/dashboard')->assertSee('Feed');
    }

    public function test_the_owner_is_advised_to_use_16_by_9_but_any_shape_is_accepted(): void
    {
        $o = $this->owner();
        $page = $this->actingAs($o)->get('/admin/feed')->assertOk()->getContent();
        $this->assertGreaterThanOrEqual(2, substr_count($page, '16:9'), 'the advice is next to the story and the news picture');
        $this->assertStringContainsString('Any other shape is accepted', $page);
        foreach ([[1920, 1080], [1000, 1000], [600, 1400], [3000, 500]] as [$w, $h]) {
            $this->actingAs($o)->post('/admin/feed/stories', ['picture' => $this->img("s{$w}.jpg", $w, $h)])->assertSessionHas('status')->assertSessionHasNoErrors();
            $this->actingAs($o)->post('/admin/feed', ['title' => "T{$w}", 'body' => 'x', 'picture' => $this->img("n{$w}.png", $w, $h)])->assertSessionHas('status')->assertSessionHasNoErrors();
        }
        $this->assertCount(4, app(FeedService::class)->activeStories());
    }

    public function test_featured_posts_come_first_then_the_newest(): void
    {
        $o = $this->owner();
        $this->nowIs('2026-12-01 10:00:00');
        $old = app(NewsService::class)->create($o, ['title' => 'Old', 'body' => 'x']);
        $this->nowIs('2026-12-02 10:00:00');
        $mid = app(NewsService::class)->create($o, ['title' => 'Mid', 'body' => 'x']);
        $this->nowIs('2026-12-03 10:00:00');
        $new = app(NewsService::class)->create($o, ['title' => 'New', 'body' => 'x']);
        $titles = fn () => array_column(app(NewsService::class)->published(), 'title');
        $this->assertSame(['New', 'Mid', 'Old'], $titles(), 'nothing featured: newest first');

        $this->actingAs($o)->post("/admin/feed/{$old}/feature")->assertSessionHas('status');
        $this->assertSame(['Old', 'New', 'Mid'], $titles(), 'a featured post is on top, then the newest');
        $this->actingAs($o)->post("/admin/feed/{$mid}/feature");
        $this->assertSame(['Mid', 'Old', 'New'], $titles(), 'several featured: newest of them first, then the rest newest first');
        $this->assertTrue(app(NewsService::class)->published()[0]['featured']);
        $this->assertFalse(app(NewsService::class)->published()[2]['featured']);

        $this->actingAs($o)->post("/admin/feed/{$old}/unfeature");
        $this->actingAs($o)->post("/admin/feed/{$mid}/unfeature");
        $this->assertSame(['New', 'Mid', 'Old'], $titles(), 'unfeatured: back to newest first');
        $this->assertDatabaseHas('audit_logs', ['action' => 'news.feature']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'news.unfeature']);
        $this->actingAs($o)->post("/admin/feed/{$old}/unfeature")->assertSessionHas('status');   // already off: harmless
    }

    public function test_a_hidden_featured_post_is_not_shown_and_the_public_page_marks_the_featured_one(): void
    {
        $o = $this->owner();
        $a = app(NewsService::class)->create($o, ['title' => 'Plain', 'body' => 'x']);
        $b = app(NewsService::class)->create($o, ['title' => 'Big news', 'body' => 'x'], null, false, true);
        $html = $this->get('/feed')->assertOk()->getContent();
        $this->assertStringContainsString('★ Featured', $html);
        $this->assertLessThan(strpos($html, 'Plain'), strpos($html, 'Big news'), 'the featured one is first on the page');
        app(NewsService::class)->setPublished($o, $b, false);
        $this->assertStringNotContainsString('Big news', $this->get('/feed')->getContent());
        $this->assertStringNotContainsString('★ Featured', $this->get('/feed')->getContent());
        $this->assertNotNull($a);
    }

    public function test_the_edit_form_and_the_new_post_form_can_feature_a_post(): void
    {
        $o = $this->owner();
        $this->actingAs($o)->post('/admin/feed', ['title' => 'Cup', 'body' => 'x', 'featured' => '1'])->assertSessionHas('status');
        $id = (int) DB::table('news_posts')->value('id');
        $this->assertSame(1, (int) DB::table('news_posts')->value('is_featured'));
        $this->actingAs($o)->post("/admin/feed/{$id}", ['title' => 'Cup', 'body' => 'x'])->assertSessionHas('status');   // the box is not ticked: unfeatured
        $this->assertSame(0, (int) DB::table('news_posts')->value('is_featured'));
        $this->actingAs($o)->post("/admin/feed/{$id}", ['title' => 'Cup', 'body' => 'x', 'featured' => '1']);
        $this->assertSame(1, (int) DB::table('news_posts')->value('is_featured'));
    }

    public function test_every_post_and_story_can_be_edited_and_deleted_from_the_feed_page(): void
    {
        $o = $this->owner();
        $this->actingAs($o)->post('/admin/feed/stories', ['picture' => $this->img()]);
        $this->actingAs($o)->post('/admin/feed', ['title' => 'Cup', 'body' => 'x']);
        $page = $this->actingAs($o)->get('/admin/feed')->assertOk()->getContent();
        foreach (['Change picture', 'Delete now', '>Edit<', '☆ Feature', 'Hide', '>Delete<', 'Save changes'] as $needle) {
            $this->assertStringContainsString($needle, $page, $needle);
        }
    }

    public function test_a_story_picture_can_be_changed_and_it_keeps_its_time_and_the_old_file_goes(): void
    {
        $o = $this->owner();
        $this->nowIs('2026-12-01 10:00:00');
        app(FeedService::class)->addStory($o, $this->img('first.jpg'));
        $row = DB::table('feed_stories')->first();
        $before = $this->files();
        $this->assertCount(1, $before);
        $this->nowIs('2026-12-01 18:00:00');
        $this->actingAs($o)->post("/admin/feed/stories/{$row->id}", ['picture' => $this->img('second.png', 1280, 720)])->assertSessionHas('status');
        $after = DB::table('feed_stories')->first();
        $this->assertSame($row->expires_at, $after->expires_at, 'the 24 hours do not start again');
        $this->assertNotSame($row->image_path, $after->image_path);
        $this->assertCount(1, $this->files(), 'only the new file is left');
        $this->assertFileDoesNotExist($this->root.'/'.$row->image_path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'feed.story_update']);
        $this->actingAs($o)->post("/admin/feed/stories/{$row->id}", ['picture' => UploadedFile::fake()->createWithContent('x.jpg', 'nope')])->assertSessionHasErrors();
        $this->assertSame($after->image_path, DB::table('feed_stories')->value('image_path'), 'a refused picture changes nothing');
        $this->actingAs($o)->post('/admin/feed/stories/99999', ['picture' => $this->img()])->assertNotFound();
        $this->assertCount(1, $this->files(), 'a refused or missing story leaves no stray file');
    }

    public function test_only_people_with_the_news_permission_can_feature_or_change_stories(): void
    {
        $o = $this->owner();
        $id = app(NewsService::class)->create($o, ['title' => 'Cup', 'body' => 'x']);
        app(FeedService::class)->addStory($o, $this->img());
        $sid = (int) DB::table('feed_stories')->value('id');
        $staff = $this->staff();
        $this->actingAs($staff)->post("/admin/feed/{$id}/feature")->assertForbidden();
        $this->actingAs($staff)->post("/admin/feed/stories/{$sid}", ['picture' => $this->img()])->assertForbidden();
        $this->assertSame(0, (int) DB::table('news_posts')->value('is_featured'));
        auth()->logout();
        $this->post("/admin/feed/{$id}/feature")->assertRedirect('/login');
    }

    public function test_the_owner_uses_the_feed_screens_and_nobody_else_can(): void
    {
        $o = $this->owner();
        $this->actingAs($o)->get('/admin/feed')->assertOk()->assertSee('Post story')->assertSee('Keep this post');
        $this->actingAs($o)->post('/admin/feed/stories', ['picture' => $this->img()])->assertSessionHas('status');
        $this->actingAs($o)->post('/admin/feed', ['title' => 'Cup final', 'body' => 'Saturday.', 'keep' => '1', 'picture' => $this->img()])->assertSessionHas('status');
        $this->actingAs($o)->get('/admin/feed')->assertSee('Kept')->assertSee('until');
        $id = (int) DB::table('news_posts')->value('id');
        $this->actingAs($o)->post("/admin/feed/{$id}", ['title' => 'Cup final!', 'body' => 'Sunday.'])->assertSessionHas('status');
        $this->assertFalse((bool) DB::table('news_posts')->where('id', $id)->value('keep'), 'the Keep box was empty: not kept any more');
        $this->actingAs($o)->get('/admin/feed')->assertSee('Deleted for good on');
        $this->actingAs($o)->post('/admin/feed/stories', ['picture' => UploadedFile::fake()->createWithContent('x.jpg', 'nope')])->assertSessionHasErrors();
        foreach ([$this->staff(), $this->pos()] as $u) {
            $this->actingAs($u)->get('/admin/feed')->assertForbidden();
            $this->actingAs($u)->post('/admin/feed/stories', ['picture' => $this->img()])->assertForbidden();
            $this->actingAs($u)->post("/admin/feed/{$id}/delete")->assertForbidden();
        }
        $this->actingAs($o)->post("/admin/feed/{$id}/delete")->assertSessionHas('status');
        $this->assertSame(0, DB::table('news_posts')->count());
    }

    public function test_the_cleanup_is_on_the_every_minute_schedule_and_health_watches_it(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->description)->implode('|');
        $this->assertStringContainsString('feed-purge', $events);
        $checks = collect(app(Preflight::class)->checks());
        $this->assertSame('ok', $checks->firstWhere('label', 'Picture folder (Feed)')['level']);
        $this->assertNotNull($checks->firstWhere('label', 'Upload size'));
        app(FeedService::class)->addStory($this->owner(), $this->img());
        $this->nowIs('2026-12-05 10:00:00');
        $this->assertNotNull(collect(app(Preflight::class)->checks())->firstWhere('label', 'Feed clean-up'), 'something is overdue: cron is not cleaning');
        config(['feed.root' => $this->root.'/nope']);
        $this->assertSame('fail', collect(app(Preflight::class)->checks())->firstWhere('label', 'Picture folder (Feed)')['level']);
    }

    public function test_no_page_uses_an_inline_event_handler_because_the_security_policy_blocks_it(): void
    {
        $bad = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $f) {
            if ($f->isFile() && preg_match('/\son(click|submit|change|input|load|error)\s*=/i', (string) file_get_contents($f->getPathname()))) {
                $bad[] = $f->getFilename();
            }
        }
        $this->assertSame([], $bad, 'use data-confirm or a script file instead');
    }
}
