<?php

namespace App\Http\Middleware;

use App\Support\Portal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the session at the next request when the user, or the merchant/agent
 * they belong to, has been suspended after logging in.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $portal = Portal::fromRequest($request);
        $user = $request->user($portal->guard());
        if ($user && ! $user->canLogIn()) {
            Auth::guard($portal->guard())->logout();
            $request->session()->migrate(true);
            $request->session()->regenerateToken();

            return redirect($portal->route('login'))->withErrors(['login' => 'このアカウントは現在停止中のため、ログアウトしました。運営にお問い合わせください。']);
        }

        return $next($request);
    }
}
