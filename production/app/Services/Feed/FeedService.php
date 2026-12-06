<?php

namespace App\Services\Feed;

use App\Exceptions\BookingException;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * The Feed (R37): Stories last 24 hours; News lasts 15 days unless the Owner ticks Keep.
 * When the time is up the record AND the picture file are deleted for good (the audit log keeps "what was deleted and when").
 */
class FeedService
{
    public function __construct(private FeedImages $images, private Audit $audit, private PermissionService $permissions, private BusinessClock $clock) {}

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }

    // ---------------- stories ----------------

    public function addStory(User $user, UploadedFile $file): int
    {
        abort_unless($this->permissions->can($user, 'news.manage'), 403);
        $path = $this->images->store($file);   // checked and saved first; nothing is written to the database if it is refused
        try {
            $id = DB::table('feed_stories')->insertGetId([
                'turf_id' => Turf::main()->id, 'image_path' => $path, 'created_by' => $user->id,
                'expires_at' => $this->clock->now()->addHours((int) config('feed.story_hours'))->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $this->images->delete($path);
            throw $e;
        }
        $this->audit->record('feed.story_add', ['feed_stories', $id], null, ['image' => $path], $user);

        return $id;
    }

    /** Change the picture of a live story. It keeps the time it has left (the 24 hours do not start again). */
    public function replaceStory(User $user, int $id, UploadedFile $file): void
    {
        abort_unless($this->permissions->can($user, 'news.manage'), 403);
        $path = $this->images->store($file);
        $old = null;
        try {
            DB::transaction(function () use ($user, $id, $path, &$old) {
                $s = DB::table('feed_stories')->where('id', $id)->lockForUpdate()->first();
                abort_if($s === null, 404);
                $old = $s->image_path;
                DB::table('feed_stories')->where('id', $id)->update(['image_path' => $path, 'updated_at' => now()]);
                $this->audit->record('feed.story_update', ['feed_stories', $id], ['image' => $old], ['image' => $path], $user);
            }, 3);
        } catch (\Throwable $e) {
            $this->images->delete($path);
            throw $e;
        }
        $this->images->delete($old);
    }

    /** What the public sees: stories that have not run out, newest first. @return array<int,array{id:int,url:string,expires_at:string,created_at:string}> */
    public function activeStories(): array
    {
        return DB::table('feed_stories')->where('expires_at', '>', $this->now())->orderByDesc('id')->get()
            ->map(fn ($s) => ['id' => (int) $s->id, 'url' => (string) $this->images->url($s->image_path), 'expires_at' => $s->expires_at, 'created_at' => (string) $s->created_at])->all();
    }

    /** The Owner removes a story before its time. */
    public function deleteStory(User $user, int $id): void
    {
        abort_unless($this->permissions->can($user, 'news.manage'), 403);
        $s = DB::table('feed_stories')->where('id', $id)->first();
        abort_if($s === null, 404);
        if ($this->removeStory($s, 'feed.story_delete', $user) === false) {
            throw new BookingException('FILE_LOCKED', 'The picture file could not be deleted. Try again in a minute.', 500);
        }
    }

    // ---------------- the clock ----------------

    /** Deletes what has run out. Safe to run every minute. @return array{stories:int,news:int,orphans:int,failed:int} */
    public function purgeExpired(): array
    {
        $now = $this->now();
        $r = ['stories' => 0, 'news' => 0, 'orphans' => 0, 'failed' => 0];
        foreach (DB::table('feed_stories')->where('expires_at', '<=', $now)->orderBy('id')->limit(200)->get() as $s) {
            $this->removeStory($s, 'feed.story_expired', null) ? $r['stories']++ : $r['failed']++;
        }
        $due = DB::table('news_posts')->where('keep', false)->whereNotNull('expires_at')->where('expires_at', '<=', $now)->orderBy('id')->limit(200)->get();
        foreach ($due as $n) {
            $this->removeNews($n, 'feed.news_expired', null) ? $r['news']++ : $r['failed']++;
        }
        // once a day-ish (the first minute of each hour): pictures that no record points to any more
        if ((int) $this->clock->now()->format('i') === 0) {
            $known = array_merge(DB::table('feed_stories')->pluck('image_path')->all(), DB::table('news_posts')->whereNotNull('image_path')->pluck('image_path')->all(), DB::table('products')->whereNotNull('photo_path')->pluck('photo_path')->all(), DB::table('users')->whereNotNull('avatar_path')->pluck('avatar_path')->all(), DB::table('offer_banners')->pluck('image_path')->all());
            $r['orphans'] = $this->images->sweepOrphans($known);
        }

        return $r;
    }

    private function removeStory(object $s, string $action, ?User $by): bool
    {
        if (! $this->images->delete($s->image_path)) {
            DB::table('feed_stories')->where('id', $s->id)->update(['updated_at' => now()]);   // the file is still there: try again next minute

            return false;
        }
        DB::table('feed_stories')->where('id', $s->id)->delete();
        $this->audit->record($action, ['feed_stories', $s->id], ['image' => $s->image_path, 'posted_at' => (string) $s->created_at], null, $by);

        return true;
    }

    public function removeNews(object $n, string $action, ?User $by): bool
    {
        if (! $this->images->delete($n->image_path)) {
            return false;
        }
        DB::table('news_posts')->where('id', $n->id)->delete();
        $this->audit->record($action, ['news_posts', $n->id], ['title' => $n->title, 'published_at' => (string) $n->published_at, 'image' => $n->image_path], null, $by);

        return true;
    }

    /** Pictures that exist right now (for the Health page). */
    public function counts(): array
    {
        return ['stories' => DB::table('feed_stories')->count(), 'news' => DB::table('news_posts')->count()];
    }

    public function images(): FeedImages
    {
        return $this->images;
    }

    public function lastDueForCron(): int
    {
        $now = $this->now();

        return DB::table('feed_stories')->where('expires_at', '<=', $now)->count() + DB::table('news_posts')->where('keep', false)->whereNotNull('expires_at')->where('expires_at', '<=', $now)->count();
    }
}
