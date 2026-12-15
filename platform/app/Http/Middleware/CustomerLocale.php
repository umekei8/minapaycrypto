<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Language of the customer pages (payment, link, invoice, button, receipt): ?lang=ja|en chooses it
 * and is remembered in a cookie; otherwise the browser's preference; Japanese by default.
 * Inside a merchant's site (iframe) the cookie may not be sent, so the browser preference decides.
 */
class CustomerLocale
{
    public const SUPPORTED = ['ja', 'en'];

    public const COOKIE = 'mp_lang';

    public function handle(Request $request, Closure $next): Response
    {
        $asked = $request->query('lang');
        $locale = match (true) {
            is_string($asked) && in_array($asked, self::SUPPORTED, true) => $asked,
            in_array($request->cookie(self::COOKIE), self::SUPPORTED, true) => $request->cookie(self::COOKIE),
            default => $request->getPreferredLanguage(self::SUPPORTED) ?? 'ja',
        };
        app()->setLocale($locale);
        if (is_string($asked) && in_array($asked, self::SUPPORTED, true)) {
            Cookie::queue(Cookie::make(self::COOKIE, $asked, 60 * 24 * 365, null, null, null, true, false, 'lax'));
        }

        return $next($request);
    }
}
