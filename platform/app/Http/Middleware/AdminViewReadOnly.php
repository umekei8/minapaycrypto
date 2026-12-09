<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\AdminViewController;
use App\Support\Portal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** While an operator views the merchant portal (AdminViewController), only reading is allowed there. */
class AdminViewReadOnly
{
    /** Reads that act as the merchant elsewhere (single sign-on into the agent portal). */
    private const BLOCKED_READS = ['merchant.agent.open'];

    private const ALLOWED_WRITES = ['merchant.view-as.end', 'merchant.logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $view = $request->hasSession() ? $request->session()->get('admin_view') : null;
        if (! $view || Portal::tryFromRequest($request) !== Portal::Merchant) {
            return $next($request);
        }
        $user = $request->user('merchant');
        if (! $user || $user->merchant_id !== ($view['merchant_id'] ?? null) || now()->timestamp > ($view['until'] ?? 0)) {
            AdminViewController::close($request);

            return redirect(Portal::Merchant->route('login'))->with('status', '閲覧専用モードを終了しました。');
        }
        $name = (string) $request->route()?->getName();
        $read = $request->isMethod('GET') || $request->isMethod('HEAD');
        if (($read && in_array($name, self::BLOCKED_READS, true)) || (! $read && ! in_array($name, self::ALLOWED_WRITES, true))) {
            abort(403, '運営の閲覧専用モードのため、この操作はできません。');
        }

        return $next($request);
    }
}
