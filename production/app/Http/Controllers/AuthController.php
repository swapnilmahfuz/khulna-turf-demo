<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function login(Request $request, Audit $audit): RedirectResponse
    {
        $data = $request->validate(['login' => ['required', 'string', 'max:100'], 'password' => ['required', 'string', 'max:200']]);

        if (! str_contains($data['login'], '@')) {
            $data['login'] = Phone::normalize($data['login']) ?? $data['login'];     // a mobile login works typed as +8801... too
        }
        if (! Auth::attempt(['login' => $data['login'], 'password' => $data['password'], 'is_active' => true])) {
            $audit->record('auth.login_failed', null, null, ['login' => mb_substr($data['login'], 0, 100)]);

            return back()->withInput($request->only('login'))->withErrors(['login' => 'Wrong login or password.']);
        }

        $request->session()->regenerate();
        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();
        $audit->record('auth.login', $user, null, null, $user);

        return redirect($this->landing($request));
    }

    /**
     * Where a fresh login goes: back to the page that asked for it, but never to an old chosen day
     * (a new login always starts from today), and never to another site.
     */
    private function landing(Request $request): string
    {
        $to = (string) $request->session()->pull('url.intended', '');
        $p = $to === '' ? false : parse_url($to);
        if ($p === false || (isset($p['host']) && $p['host'] !== $request->getHost()) || ! isset($p['path'])) {
            return route('dashboard');
        }
        parse_str($p['query'] ?? '', $query);
        unset($query['date']);

        return $p['path'].($query ? '?'.http_build_query($query) : '');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
