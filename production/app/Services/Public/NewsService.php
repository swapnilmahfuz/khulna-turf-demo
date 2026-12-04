<?php

namespace App\Services\Public;

use App\Exceptions\BookingException;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\Feed\FeedImages;
use App\Services\Feed\FeedService;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** News posts (R24, R37): written, edited, hidden, kept and deleted by the Owner only. A post that is not kept is deleted for good after 15 days (picture file too). */
class NewsService
{
    public function __construct(private Audit $audit, private PermissionService $permissions, private BusinessClock $clock, private FeedImages $images, private FeedService $feed) {}

    private function expiry(): string
    {
        return $this->clock->now()->addDays((int) config('feed.news_days'))->format('Y-m-d H:i:s');
    }

    /** @return array{title:string,body:string,image:?string} */
    private function clean(array $in): array
    {
        $title = trim((string) ($in['title'] ?? ''));
        $body = trim((string) ($in['body'] ?? ''));
        if ($title === '' || mb_strlen($title) > 100) {
            throw BookingException::invalid('Enter a title (up to 100 characters).');
        }
        if ($body === '' || mb_strlen($body) > 2000) {
            throw BookingException::invalid('Enter the story text (up to 2000 characters).');
        }
        $image = trim((string) ($in['image'] ?? ''));
        if ($image !== '') {
            $parts = parse_url($image);
            if (mb_strlen($image) > 300 || ! filter_var($image, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
                throw BookingException::invalid('The image link must be a full https:// address (up to 300 characters).');
            }
        }

        return ['title' => $title, 'body' => $body, 'image' => $image === '' ? null : $image];
    }

    public function create(User $user, array $in, ?UploadedFile $picture = null, bool $keep = false, bool $featured = false): int
    {
        abort_unless($this->permissions->can($user, 'news.manage'), 403);
        $v = $this->clean($in);
        $path = $picture ? $this->images->store($picture) : null;   // refused pictures stop here, before anything is saved

        try {
            return DB::transaction(function () use ($user, $v, $path, $keep, $featured) {
                $id = DB::table('news_posts')->insertGetId([
                    'turf_id' => Turf::main()->id, 'title' => $v['title'], 'body' => $v['body'], 'image_url' => $v['image'], 'image_path' => $path, 'is_published' => true, 'keep' => $keep, 'is_featured' => $featured,
                    'published_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'expires_at' => $keep ? null : $this->expiry(), 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->audit->record('news.create', ['news_post', $id], null, ['title' => $v['title'], 'keep' => $keep, 'featured' => $featured, 'picture' => $path !== null], $user);

                return $id;
            }, 3);
        } catch (\Throwable $e) {
            $this->images->delete($path);
            throw $e;
        }
    }

    /** $removePicture: take the uploaded picture away. A new $picture replaces the old one (its file is deleted). */
    public function update(User $user, int $id, array $in, ?UploadedFile $picture = null, bool $removePicture = false): void
    {
        abort_unless($this->permissions->can($user, 'news.manage'), 403);
        $v = $this->clean($in);
        $new = $picture ? $this->images->store($picture) : null;
        $oldPath = null;
        try {
            DB::transaction(function () use ($user, $id, $v, $new, $removePicture, &$oldPath) {
                $old = DB::table('news_posts')->where('id', $id)->lockForUpdate()->first();
                abort_if($old === null, 404);
                $set = ['title' => $v['title'], 'body' => $v['body'], 'image_url' => $v['image'], 'updated_by' => $user->id, 'updated_at' => now()];
                if ($new !== null || $removePicture) {
                    $set['image_path'] = $new;
                    $oldPath = $old->image_path;
                }
                DB::table('news_posts')->where('id', $id)->update($set);
                $this->audit->record('news.update', ['news_post', $id], ['title' => $old->title, 'body' => $old->body, 'image' => $old->image_url], $v + ['picture_changed' => $new !== null || $removePicture], $user);
            }, 3);
        } catch (\Throwable $e) {
            $this->images->delete($new);
            throw $e;
        }
        $this->images->delete($oldPath);   // the replaced picture is gone from the hosting too
    }

    /** Keep a post for good, or let the clock run again (15 days from NOW). */
    public function setKeep(User $user, int $id, bool $keep): void
    {
        abort_unless($this->permissions->can($user, 'news.manage'), 403);
        DB::transaction(function () use ($user, $id, $keep) {
            $old = DB::table('news_posts')->where('id', $id)->lockForUpdate()->first();
            abort_if($old === null, 404);
            if ((bool) $old->keep === $keep) {
                return;
            }
            DB::table('news_posts')->where('id', $id)->update(['keep' => $keep, 'expires_at' => $keep ? null : $this->expiry(), 'updated_by' => $user->id, 'updated_at' => now()]);
            $this->audit->record($keep ? 'news.keep' : 'news.unkeep', ['news_post', $id], ['keep' => (bool) $old->keep, 'expires_at' => $old->expires_at], ['keep' => $keep], $user);
        }, 3);
    }

    /** Featured posts show at the top of the Feed (newest featured first); every other post follows, newest first. */
    public function setFeatured(User $user, int $id, bool $featured): void
    {
        abort_unless($this->permissions->can($user, 'news.manage'), 403);
        DB::transaction(function () use ($user, $id, $featured) {
            $old = DB::table('news_posts')->where('id', $id)->lockForUpdate()->first();
            abort_if($old === null, 404);
            if ((bool) $old->is_featured === $featured) {
                return;
            }
            DB::table('news_posts')->where('id', $id)->update(['is_featured' => $featured, 'updated_by' => $user->id, 'updated_at' => now()]);
            $this->audit->record($featured ? 'news.feature' : 'news.unfeature', ['news_post', $id], ['featured' => (bool) $old->is_featured], ['featured' => $featured], $user);
        }, 3);
    }

    /** The Owner deletes a post now (record and picture). */
    public function delete(User $user, int $id): void
    {
        abort_unless($this->permissions->can($user, 'news.manage'), 403);
        $n = DB::table('news_posts')->where('id', $id)->first();
        abort_if($n === null, 404);
        if (! $this->feed->removeNews($n, 'news.delete', $user)) {
            throw new BookingException('FILE_LOCKED', 'The picture file could not be deleted. Try again in a minute.', 500);
        }
    }

    /** Hide or show a post again. */
    public function setPublished(User $user, int $id, bool $published): void
    {
        abort_unless($this->permissions->can($user, 'news.manage'), 403);
        $n = DB::table('news_posts')->where('id', $id)->update(['is_published' => $published, 'updated_by' => $user->id, 'updated_at' => now()]);
        abort_if($n === 0 && ! DB::table('news_posts')->where('id', $id)->exists(), 404);
        $this->audit->record($published ? 'news.publish' : 'news.unpublish', ['news_post', $id], null, null, $user);
    }

    /** What the public sees: published posts, featured ones first, then the newest. */
    public function published(): array
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s');

        return DB::table('news_posts')->where('is_published', true)->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->orderByDesc('is_featured')->orderByDesc('published_at')->orderByDesc('id')->get(['id', 'title', 'body', 'image_url', 'image_path', 'published_at', 'is_featured'])
            ->map(fn ($r) => ['id' => $r->id, 'title' => $r->title, 'body' => $r->body, 'image_url' => $this->images->url($r->image_path) ?? $r->image_url, 'published_at' => $r->published_at, 'featured' => (bool) $r->is_featured])->all();
    }

    public function all(): array
    {
        return DB::table('news_posts')->orderByDesc('is_featured')->orderByDesc('published_at')->orderByDesc('id')->get()->map(fn ($r) => (array) $r + ['picture_url' => $this->images->url($r->image_path)])->all();
    }
}
