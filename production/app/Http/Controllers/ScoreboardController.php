<?php

namespace App\Http\Controllers;

use App\Services\Ops\ScoreboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ScoreboardController extends Controller
{
    public function index(ScoreboardService $sb): View
    {
        $row = $sb->current();

        return view('admin.scoreboard', ['s' => $sb->state($row), 'token' => $row->display_token]);
    }

    public function act(Request $request, ScoreboardService $sb): JsonResponse|RedirectResponse
    {
        $d = $request->validate(['action' => ['nullable', 'string', 'max:20'], 'team_a' => ['nullable', 'string', 'max:60'], 'team_b' => ['nullable', 'string', 'max:60']]);
        $state = $sb->act($request->user(), (string) ($d['action'] ?? ''), $d['team_a'] ?? null, $d['team_b'] ?? null);

        return $request->expectsJson() ? response()->json($state) : back();
    }

    /** PUBLIC with the secret display link: the big-screen view. */
    public function tv(string $token, ScoreboardService $sb): View
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{32}$/', $token) === 1 && $sb->byToken($token) !== null, 404);

        return view('admin.tv', ['token' => $token, 's' => $sb->byToken($token)]);
    }

    public function api(string $token, ScoreboardService $sb): JsonResponse
    {
        $s = preg_match('/^[A-Za-z0-9]{32}$/', $token) === 1 ? $sb->byToken($token) : null;
        abort_if($s === null, 404);

        return response()->json($s)->header('Cache-Control', 'no-store');
    }
}
