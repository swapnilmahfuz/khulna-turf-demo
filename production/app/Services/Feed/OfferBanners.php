<?php

namespace App\Services\Feed;

use App\Exceptions\BookingException;
use App\Models\User;
use App\Services\Audit;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Offer / tournament banners on the public slot page (R54). The Owner (permission news.manage) uploads up to 5 wide pictures (16:9);
 * each can be hidden, can end on a date, and can have a short caption and a button link. Pictures are checked and re-drawn like every Feed picture.
 */
class OfferBanners
{
    public const MAX = 5;

    public function __construct(private FeedImages $images, private Audit $audit, private PermissionService $permissions, private BusinessClock $clock) {}

    private function allow(User $user): void
    {
        abort_unless($this->permissions->can($user, 'news.manage'), 403);
    }

    /** @return array{title:?string,link:?string,ends_on:?string} */
    private function clean(array $in): array
    {
        $title = trim((string) ($in['title'] ?? ''));
        if (mb_strlen($title) > 60) {
            throw BookingException::invalid('The caption can have at most 60 characters.');
        }
        $link = trim((string) ($in['link_url'] ?? ''));
        if ($link !== '' && (mb_strlen($link) > 200 || ! preg_match('#^https://[^\s"<>]+$#i', $link))) {
            throw BookingException::invalid('The button link must start with https:// (for example a WhatsApp or Facebook link).');
        }
        $ends = trim((string) ($in['ends_on'] ?? ''));
        if ($ends !== '' && (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ends) || date('Y-m-d', strtotime($ends)) !== $ends)) {
            throw BookingException::invalid('Choose a valid last day.');
        }

        return ['title' => $title === '' ? null : $title, 'link' => $link === '' ? null : $link, 'ends_on' => $ends === '' ? null : $ends];
    }

    /** @return array<int,array<string,mixed>> every banner, newest first (for the Owner's page) */
    public function all(): array
    {
        $today = $this->clock->today();

        return DB::table('offer_banners')->orderByDesc('id')->get()->map(fn ($b) => [
            'id' => $b->id, 'url' => $this->images->url($b->image_path), 'title' => $b->title, 'link_url' => $b->link_url, 'ends_on' => $b->ends_on, 'is_active' => (bool) $b->is_active,
            'ended' => $b->ends_on !== null && $b->ends_on < $today,
        ])->all();
    }

    /** @return array<int,array{url:string,title:?string,link_url:?string}> what the public sees: switched on and not past the last day */
    public function visible(): array
    {
        $today = $this->clock->today();

        return DB::table('offer_banners')->where('is_active', true)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))
            ->orderByDesc('id')->limit(self::MAX)->get()
            ->map(fn ($b) => ['url' => (string) $this->images->url($b->image_path), 'title' => $b->title, 'link_url' => $b->link_url])->all();
    }

    public function create(User $user, array $in, ?UploadedFile $picture): int
    {
        $this->allow($user);
        $v = $this->clean($in);
        if ($picture === null) {
            throw BookingException::invalid('Choose the banner picture.');
        }
        if (DB::table('offer_banners')->count() >= self::MAX) {
            throw BookingException::invalid('There can be at most '.self::MAX.' banners. Delete an old one first.');
        }
        $path = $this->images->store($picture, 'offers');
        try {
            return DB::transaction(function () use ($user, $v, $path) {
                $id = DB::table('offer_banners')->insertGetId(['image_path' => $path, 'title' => $v['title'], 'link_url' => $v['link'], 'ends_on' => $v['ends_on'], 'is_active' => true,
                    'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
                $this->audit->record('offer.create', ['offer_banner', $id], null, ['title' => $v['title'], 'ends_on' => $v['ends_on']], $user);

                return $id;
            }, 3);
        } catch (\Throwable $e) {
            $this->images->delete($path);
            throw $e;
        }
    }

    public function update(User $user, int $id, array $in, ?UploadedFile $picture, bool $active): void
    {
        $this->allow($user);
        $v = $this->clean($in);
        $old = DB::table('offer_banners')->where('id', $id)->first();
        abort_if($old === null, 404);
        $path = $picture !== null ? $this->images->store($picture, 'offers') : $old->image_path;
        DB::transaction(function () use ($user, $id, $v, $path, $active, $old) {
            DB::table('offer_banners')->where('id', $id)->update(['image_path' => $path, 'title' => $v['title'], 'link_url' => $v['link'], 'ends_on' => $v['ends_on'], 'is_active' => $active, 'updated_at' => now()]);
            $this->audit->record('offer.update', ['offer_banner', $id], ['title' => $old->title, 'ends_on' => $old->ends_on, 'is_active' => (bool) $old->is_active], ['title' => $v['title'], 'ends_on' => $v['ends_on'], 'is_active' => $active], $user);
        }, 3);
        if ($path !== $old->image_path) {
            $this->images->delete($old->image_path);
        }
    }

    public function delete(User $user, int $id): void
    {
        $this->allow($user);
        $old = DB::table('offer_banners')->where('id', $id)->first();
        abort_if($old === null, 404);
        DB::transaction(function () use ($user, $id, $old) {
            DB::table('offer_banners')->where('id', $id)->delete();
            $this->audit->record('offer.delete', ['offer_banner', $id], ['title' => $old->title], null, $user);
        }, 3);
        $this->images->delete($old->image_path);
    }
}
