<?php

namespace App\Http\Controllers;

use App\Services\Audit;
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

        if (! Auth::attempt(['login' => $data['login'], 'password' => $data['password'], 'is_active' => true])) {
            $audit->record('auth.login_failed', null, null, ['login' => mb_substr($data['login'], 0, 100)]);

            return back()->withInput($request->only('login'))->withErrors(['login' => 'Wrong login or password.']);
        }

        $request->session()->regenerate();
        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();
        $audit->record('auth.login', $user, null, null, $user);

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
