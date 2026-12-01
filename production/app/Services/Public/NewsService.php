<?php

namespace App\Services\Public;

use App\Exceptions\BookingException;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;

/** News and stories (R24): written, edited, hidden and shown by the Owner only; never deleted. */
class NewsService
{
    public function __construct(private Audit $audit, private PermissionService $permissions, private BusinessClock $clock) {}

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

    public function create(User $user, array $in): int
    {
        abort_unless($this->permissions->can($user, 'news.manage'), 403);
        $v = $this->clean($in);

        return DB::transaction(function () use ($user, $v) {
            $id = DB::table('news_posts')->insertGetId([
                'turf_id' => Turf::main()->id, 'title' => $v['title'], 'body' => $v['body'], 'image_url' => $v['image'], 'is_published' => true,
                'published_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record('news.create', ['news_post', $id], null, ['title' => $v['title']], $user);

            return $id;
        }, 3);
    }

    public function update(User $user, int $id, array $in): void
    {
        abort_unless($this->permissions->can($user, 'news.manage'), 403);
        $v = $this->clean($in);
        DB::transaction(function () use ($user, $id, $v) {
            $old = DB::table('news_posts')->where('id', $id)->lockForUpdate()->first();
            abort_if($old === null, 404);
            DB::table('news_posts')->where('id', $id)->update(['title' => $v['title'], 'body' => $v['body'], 'image_url' => $v['image'], 'updated_by' => $user->id, 'updated_at' => now()]);
            $this->audit->record('news.update', ['news_post', $id], ['title' => $old->title, 'body' => $old->body, 'image' => $old->image_url], $v, $user);
        }, 3);
    }

    /** Hide or show a post again. There is no delete. */
    public function setPublished(User $user, int $id, bool $published): void
    {
        abort_unless($this->permissions->can($user, 'news.manage'), 403);
        $n = DB::table('news_posts')->where('id', $id)->update(['is_published' => $published, 'updated_by' => $user->id, 'updated_at' => now()]);
        abort_if($n === 0 && ! DB::table('news_posts')->where('id', $id)->exists(), 404);
        $this->audit->record($published ? 'news.publish' : 'news.unpublish', ['news_post', $id], null, null, $user);
    }

    /** What the public sees: published posts, newest first. */
    public function published(): array
    {
        return DB::table('news_posts')->where('is_published', true)->orderByDesc('published_at')->orderByDesc('id')->get(['id', 'title', 'body', 'image_url', 'published_at'])->map(fn ($r) => (array) $r)->all();
    }

    public function all(): array
    {
        return DB::table('news_posts')->orderByDesc('published_at')->orderByDesc('id')->get()->map(fn ($r) => (array) $r)->all();
    }
}
