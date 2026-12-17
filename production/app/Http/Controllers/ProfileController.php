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

    /** R78: the Owner and a Managing partner can change THEIR OWN display name (for example the Owner account is called "Khulna Turf"). Nobody can change another person's. */
    public function name(Request $request, Audit $audit): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isOwnerLike(), 403);
        $d = $request->validate(['name' => ['required', 'string', 'max:100']], ['name.required' => 'Write the name.']);
        $name = trim($d['name']);
        if ($name === '') {
            return back()->withErrors(['name' => 'Write the name.']);
        }
        $old = $user->name;
        $user->forceFill(['name' => $name])->save();
        $audit->record('profile.name_set', $user, ['name' => $old], ['name' => $name], $user);

        return redirect()->route('profile')->with('status', 'Your name was saved.');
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
