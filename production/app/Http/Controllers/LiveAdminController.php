<?php

namespace App\Http\Controllers;

use App\Services\Public\LiveService;
use App\Services\Settings;
use App\Services\Streaming\DeviceService;
use App\Services\Streaming\YouTubeLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Live control: the two switches, the Stream Boxes, the YouTube connection and the latest broadcasts (Phase 6 + 6b). */
class LiveAdminController extends Controller
{
    public function index(LiveService $live, Settings $settings, DeviceService $devices, YouTubeLink $youtube): View
    {
        return view('admin.live', [
            's' => $live->settings(), 'url' => (string) $settings->get('public_stream_url', ''), 'state' => $live->publicState(),
            'devices' => $devices->list(), 'yt' => $youtube->connection(), 'ytConfigured' => $youtube->configured(),
            'broadcasts' => DB::table('stream_broadcasts')->orderByDesc('id')->limit(12)->get(),
        ]);
    }

    public function deviceStore(Request $request, DeviceService $devices): RedirectResponse
    {
        $d = $devices->create($request->user(), (string) $request->validate(['name' => ['required', 'string', 'max:80']])['name']);

        return back()->with('new_token', $d['token'])->with('status', 'Stream Box added. Copy its token now: it is shown only once.');
    }

    public function deviceRotate(Request $request, int $id, DeviceService $devices): RedirectResponse
    {
        return back()->with('new_token', $devices->rotate($request->user(), $id))->with('status', 'New token made. The old one stopped working. Copy the new one now: it is shown only once.');
    }

    public function deviceOff(Request $request, int $id, DeviceService $devices): RedirectResponse
    {
        $devices->deactivate($request->user(), $id);

        return back()->with('status', 'Stream Box switched off.');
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
