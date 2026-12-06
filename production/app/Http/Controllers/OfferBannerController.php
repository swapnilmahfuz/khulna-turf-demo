<?php

namespace App\Http\Controllers;

use App\Services\Feed\OfferBanners;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The Owner's offer banners for the public slot page (R54). */
class OfferBannerController extends Controller
{
    private function rules(): array
    {
        return ['title' => ['nullable', 'string', 'max:60'], 'link_url' => ['nullable', 'string', 'max:200'], 'ends_on' => ['nullable', 'date_format:Y-m-d'], 'picture' => ['nullable', 'file', 'max:'.config('feed.max_kb')]];
    }

    public function store(Request $request, OfferBanners $banners): RedirectResponse
    {
        $banners->create($request->user(), $request->validate($this->rules()), $request->file('picture'));

        return back()->with('status', 'The banner is on the public slot page.');
    }

    public function update(Request $request, OfferBanners $banners, int $id): RedirectResponse
    {
        $banners->update($request->user(), $id, $request->validate($this->rules()), $request->file('picture'), $request->boolean('is_active'));

        return back()->with('status', 'The banner was saved.');
    }

    public function destroy(Request $request, OfferBanners $banners, int $id): RedirectResponse
    {
        $banners->delete($request->user(), $id);

        return back()->with('status', 'The banner was deleted.');
    }
}
