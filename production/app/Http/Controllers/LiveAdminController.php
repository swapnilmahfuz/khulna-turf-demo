<?php

namespace App\Http\Controllers;

use App\Services\Public\LiveService;
use App\Services\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The simple Live control of Phase 6 (the Owner's two switches and the YouTube link). Phase 6b adds the real broadcasts. */
class LiveAdminController extends Controller
{
    public function index(LiveService $live, Settings $settings): View
    {
        return view('admin.live', ['s' => $live->settings(), 'url' => (string) $settings->get('public_stream_url', ''), 'state' => $live->publicState()]);
    }

    public function update(Request $request, LiveService $live): RedirectResponse
    {
        $data = $request->validate(['camera_live' => ['nullable', 'boolean'], 'public_live_enabled' => ['nullable', 'boolean'], 'stream_url' => ['nullable', 'string', 'max:300']]);
        $live->setStreamUrl($request->user(), (string) ($data['stream_url'] ?? ''));
        $live->setCameraLive($request->user(), $request->boolean('camera_live'));
        $live->setPublicLive($request->user(), $request->boolean('public_live_enabled'));

        return back()->with('status', 'Live settings saved.');
    }
}
