<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('admin.role:super,admin') */
class EnsureAdminRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless($request->user('admin')?->hasRole(...$roles), 403, 'この画面を利用する権限がありません。');

        return $next($request);
    }
}
