<?php

namespace Aprog\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeConsole
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $ability = config('aprog.console.ability', 'viewAprogConsole');

        abort_unless($user !== null && is_string($ability) && trim($ability) !== '', 403);

        Gate::forUser($user)->authorize($ability);

        return $next($request);
    }
}
