<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Route middleware: role:owner  or  role:owner,staff. Server-side; hiding a button is only convenience. */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (in_array('owner', $roles, true)) {
            $roles[] = 'partner';   // R78: a Managing partner passes wherever the Owner does
        }
        abort_unless($user && $user->is_active && in_array($user->role, $roles, true), 403);

        return $next($request);
    }
}
