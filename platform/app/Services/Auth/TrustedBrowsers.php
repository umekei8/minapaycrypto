<?php

namespace App\Services\Auth;

use App\Models\TrustedBrowser;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * "Skip the code in this browser for N days" (merchants and agents only).
 * The cookie holds a random token; only its SHA-256 hash is stored.
 */
class TrustedBrowsers
{
    private function cookieName(User $user): string
    {
        return 'mp_tb_'.$user::USER_TYPE;
    }

    public function isTrusted(User $user, Request $request): bool
    {
        $days = $user->portal()->trustedBrowserDays();
        $token = $request->cookie($this->cookieName($user));
        if ($days <= 0 || ! is_string($token) || $token === '') {
            return false;
        }

        return TrustedBrowser::where('token_hash', hash('sha256', $token))
            ->where('user_type', $user::USER_TYPE)->where('user_id', $user->getKey())
            ->where('expires_at', '>', now())->exists();
    }

    public function remember(User $user, Request $request): void
    {
        $days = $user->portal()->trustedBrowserDays();
        if ($days <= 0) {
            return;
        }
        $token = Str::random(64);
        TrustedBrowser::create([
            'user_type' => $user::USER_TYPE, 'user_id' => $user->getKey(), 'token_hash' => hash('sha256', $token),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''), 'expires_at' => now()->addDays($days),
        ]);
        Cookie::queue(Cookie::make($this->cookieName($user), $token, $days * 24 * 60, null, null, null, true, false, 'lax'));
    }

    /** Called after a password or 2FA change: every browser must enter a code again. */
    public function forgetAll(User $user): void
    {
        TrustedBrowser::where('user_type', $user::USER_TYPE)->where('user_id', $user->getKey())->delete();
    }
}
