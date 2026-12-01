<?php

namespace App\Http\Controllers;

use App\Services\Streaming\YouTubeLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class YouTubeController extends Controller
{
    public function connect(Request $request, YouTubeLink $link): RedirectResponse
    {
        if (! $link->configured()) {
            return redirect()->route('admin.live')->withErrors(['youtube' => 'Google keys are not set yet (GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in .env).']);
        }
        $state = Str::random(40);
        $request->session()->put('youtube_oauth_state', $state);

        return redirect()->away($link->authUrl($request->user(), $state, route('youtube.callback')));
    }

    public function callback(Request $request, YouTubeLink $link): RedirectResponse
    {
        $expected = (string) $request->session()->pull('youtube_oauth_state', '');
        $back = redirect()->route('admin.live');
        if ($request->query('error') || $expected === '' || ! hash_equals($expected, (string) $request->query('state')) || (string) $request->query('code') === '') {
            return $back->withErrors(['youtube' => 'YouTube was not connected (cancelled or the page expired). Try again.']);
        }
        try {
            $link->complete($request->user(), (string) $request->query('code'), route('youtube.callback'));
        } catch (\RuntimeException $e) {
            return $back->withErrors(['youtube' => $e->getMessage()]);
        }

        return $back->with('status', 'YouTube connected.');
    }
}
