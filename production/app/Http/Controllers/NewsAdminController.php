<?php

namespace App\Http\Controllers;

use App\Services\Public\NewsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NewsAdminController extends Controller
{
    public function index(NewsService $news): View
    {
        return view('admin.news', ['posts' => $news->all()]);
    }

    private function rules(): array
    {
        return ['title' => ['required', 'string', 'max:100'], 'body' => ['required', 'string', 'max:2000'], 'image' => ['nullable', 'string', 'max:300']];
    }

    public function store(Request $request, NewsService $news): RedirectResponse
    {
        $news->create($request->user(), $request->validate($this->rules()));

        return back()->with('status', 'The post was published.');
    }

    public function update(Request $request, NewsService $news, int $id): RedirectResponse
    {
        $news->update($request->user(), $id, $request->validate($this->rules()));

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

        return back()->with('status', 'The post is hidden from the public. It is not deleted.');
    }
}
