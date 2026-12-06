<?php

namespace App\Http\Controllers;

use App\Services\Feed\FeedService;
use App\Services\Public\NewsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The Owner's Feed page: stories (24 hours) and news (15 days unless kept). */
class NewsAdminController extends Controller
{
    public function index(NewsService $news, FeedService $feed): View
    {
        return view('admin.news', ['banners' => app(\App\Services\Feed\OfferBanners::class)->all(), 'bannerMax' => \App\Services\Feed\OfferBanners::MAX, 'posts' => $news->all(), 'stories' => $feed->activeStories(), 'days' => (int) config('feed.news_days'), 'hours' => (int) config('feed.story_hours'), 'maxMb' => (int) round(config('feed.max_kb') / 1024)]);
    }

    private function rules(): array
    {
        return ['title' => ['required', 'string', 'max:100'], 'body' => ['required', 'string', 'max:2000'], 'image' => ['nullable', 'string', 'max:300'], 'picture' => ['nullable', 'file', 'max:'.config('feed.max_kb')], 'keep' => ['nullable', 'boolean'], 'remove_picture' => ['nullable', 'boolean']];
    }

    public function store(Request $request, NewsService $news): RedirectResponse
    {
        $news->create($request->user(), $request->validate($this->rules()), $request->file('picture'), $request->boolean('keep'), $request->boolean('featured'));

        return back()->with('status', 'The post was published.');
    }

    public function update(Request $request, NewsService $news, int $id): RedirectResponse
    {
        $news->update($request->user(), $id, $request->validate($this->rules()), $request->file('picture'), $request->boolean('remove_picture'));
        $news->setKeep($request->user(), $id, $request->boolean('keep'));
        $news->setFeatured($request->user(), $id, $request->boolean('featured'));

        return back()->with('status', 'The post was saved.');
    }

    public function publish(Request $request, NewsService $news, int $id): RedirectResponse
    {
        $news->setPublished($request->user(), $id, true);

        return back()->with('status', 'The post is visible again.');
    }

    public function unpublish(Request $request, NewsService $news, int $id): RedirectResponse
    {
        $news->setPublished($request->user(), $id, false);

        return back()->with('status', 'The post is hidden from the public.');
    }

    public function feature(Request $request, NewsService $news, int $id): RedirectResponse
    {
        $news->setFeatured($request->user(), $id, true);

        return back()->with('status', 'The post is featured: it shows at the top of the Feed.');
    }

    public function unfeature(Request $request, NewsService $news, int $id): RedirectResponse
    {
        $news->setFeatured($request->user(), $id, false);

        return back()->with('status', 'The post is no longer featured.');
    }

    public function destroy(Request $request, NewsService $news, int $id): RedirectResponse
    {
        $news->delete($request->user(), $id);

        return back()->with('status', 'The post and its picture were deleted for good.');
    }

    public function storyStore(Request $request, FeedService $feed): RedirectResponse
    {
        $request->validate(['picture' => ['required', 'file', 'max:'.config('feed.max_kb')]]);
        $feed->addStory($request->user(), $request->file('picture'));

        return back()->with('status', 'The story is live for '.(int) config('feed.story_hours').' hours.');
    }

    public function storyUpdate(Request $request, FeedService $feed, int $id): RedirectResponse
    {
        $request->validate(['picture' => ['required', 'file', 'max:'.config('feed.max_kb')]]);
        $feed->replaceStory($request->user(), $id, $request->file('picture'));

        return back()->with('status', 'The story picture was changed. It keeps its time.');
    }

    public function storyDestroy(Request $request, FeedService $feed, int $id): RedirectResponse
    {
        $feed->deleteStory($request->user(), $id);

        return back()->with('status', 'The story was deleted.');
    }
}
