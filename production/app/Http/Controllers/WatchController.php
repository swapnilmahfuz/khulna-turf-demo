<?php

namespace App\Http\Controllers;

use App\Services\Settings;
use App\Services\Streaming\WatchViewer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The booked customer's own watch page (docs/12 §4). Own session key; never a staff login. */
class WatchController extends Controller
{
    private function contact(Settings $settings): array
    {
        $phone = trim((string) $settings->get('contact_phone'));

        return ['phone' => $phone, 'tel' => preg_replace('/[^0-9+]/', '', $phone)];
    }

    public function show(Request $request, Settings $settings): View|RedirectResponse
    {
        if ($request->session()->has('watch_credential_id')) {
            return redirect()->route('watch.session');
        }

        return view('watch.login', ['contact' => $this->contact($settings), 'live' => false]);
    }

    public function login(Request $request, WatchViewer $viewer): RedirectResponse
    {
        $data = $request->validate(['watch_id' => ['required', 'string', 'max:20'], 'password' => ['required', 'string', 'max:20']]);
        $r = $viewer->attempt($data['watch_id'], $data['password'], (string) $request->ip(), (string) $request->userAgent());
        if (! $r['ok']) {
            $msg = isset($r['locked_minutes']) ? 'Too many wrong tries. Please wait '.$r['locked_minutes'].' minute(s) and try again.' : 'Watch ID or password is not correct.';

            return back()->withErrors(['watch' => $msg])->onlyInput('watch_id');
        }
        $request->session()->regenerate();
        $request->session()->put('watch_credential_id', $r['credential_id']);

        return redirect()->route('watch.session');
    }

    public function session(Request $request, WatchViewer $viewer, Settings $settings): View|RedirectResponse
    {
        $id = $request->session()->get('watch_credential_id');
        if ($id === null) {
            return redirect()->route('watch');
        }
        $status = $viewer->status((int) $id);
        if ($status['state'] === 'invalid') {
            $request->session()->forget('watch_credential_id');
        }

        return view('watch.session', ['status' => $status, 'contact' => $this->contact($settings), 'live' => false]);
    }

    public function status(Request $request, WatchViewer $viewer): JsonResponse
    {
        $id = $request->session()->get('watch_credential_id');
        abort_if($id === null, 401);

        return response()->json($viewer->status((int) $id))->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget('watch_credential_id');

        return redirect()->route('watch');
    }
}
