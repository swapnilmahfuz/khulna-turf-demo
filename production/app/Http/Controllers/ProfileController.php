<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Services\Audit;
use App\Services\Feed\FeedImages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Everybody who is logged in (Owner, Staff, shop operator) can set or remove THEIR OWN profile picture. Nobody can touch another person's. */
class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('profile.show', ['u' => $request->user()]);
    }

    public function photo(Request $request, FeedImages $images, Audit $audit): RedirectResponse
    {
        $request->validate(
            ['photo' => ['required', 'file', 'max:'.(int) config('feed.max_kb')]],
            ['photo.required' => 'Choose a picture first.', 'photo.max' => 'The picture is too big (at most '.(int) round(config('feed.max_kb') / 1024).' MB).', 'photo.file' => 'The picture did not upload. It may be too big for this hosting.'],
        );
        $user = $request->user();
        try {
            $path = $images->store($request->file('photo'), 'avatars', true);
        } catch (BookingException $e) {
            return back()->withErrors(['photo' => $e->getMessage()]);
        }
        $old = $user->avatar_path;
        $user->forceFill(['avatar_path' => $path])->save();
        $images->delete($old);
        $audit->record('profile.photo_set', $user, ['avatar' => $old], ['avatar' => $path], $user);

        return redirect()->route('profile')->with('status', 'Your picture was saved.');
    }

    public function remove(Request $request, FeedImages $images, Audit $audit): RedirectResponse
    {
        $user = $request->user();
        $old = $user->avatar_path;
        if ($old !== null) {
            $user->forceFill(['avatar_path' => null])->save();
            $images->delete($old);
            $audit->record('profile.photo_removed', $user, ['avatar' => $old], null, $user);
        }

        return redirect()->route('profile')->with('status', 'Your picture was removed.');
    }
}
