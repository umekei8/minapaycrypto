<?php

namespace App\Http\Middleware;

use App\Models\TerminalToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Bearer terminal token (issued at activation). Every request re-checks terminal and merchant status. */
class AuthenticateTerminal
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken() ? TerminalToken::findActive($request->bearerToken()) : null;
        if (! $token) {
            return self::error('unauthenticated', '端末の認証が無効です。もう一度アクティベートしてください。', 401);
        }
        $terminal = $token->terminal;
        if ($terminal->status !== 'active' || ! $terminal->merchant) {
            return self::error('terminal_disabled', 'この端末は現在利用できません。運営にお問い合わせください。', 403);
        }
        if (! $terminal->merchant->isActive()) {
            return self::error('merchant_suspended', 'この加盟店は現在停止中のため、ご利用いただけません。', 403);
        }
        if (! $token->last_used_at || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->save();
        }
        $request->attributes->set('terminal', $terminal);
        $request->attributes->set('terminal_token', $token);

        return $next($request);
    }

    public static function error(string $code, string $message, int $status): Response
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status);
    }
}
