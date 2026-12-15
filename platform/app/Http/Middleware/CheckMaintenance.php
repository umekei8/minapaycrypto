<?php

namespace App\Http\Middleware;

use App\Http\Api\ApiError;
use App\Models\Setting;
use App\Support\Portal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * メンテナンス表示 (システム管理): while it is on, every page and API except the Admin portal answers 503
 * with the operator's notice. Background jobs (chain monitoring, cron) keep running.
 */
class CheckMaintenance
{
    public const CACHE = 'maintenance';

    public static function state(): array
    {
        try {
            return Cache::remember(self::CACHE, 30, fn () => (array) Setting::get('maintenance', []) + ['enabled' => false, 'message' => '']);
        } catch (\Throwable) {
            // Unreadable settings (database down, not migrated) never turn the notice on by themselves.
            return ['enabled' => false, 'message' => ''];
        }
    }

    public function handle(Request $request, Closure $next): Response
    {
        $state = self::state();
        if (! $state['enabled'] || Portal::tryFromRequest($request) === Portal::Admin) {
            return $next($request);
        }
        $message = trim((string) $state['message']) ?: 'ただいまメンテナンス中です。しばらくしてから、もう一度お試しください。';
        if ($request->is('api/v1', 'api/v1/*', 'v1', 'v1/*')) {
            // Merchant API: the documented error shape (with type).
            return ApiError::make('maintenance', $message, 503)->header('Retry-After', '600');
        }
        if ($request->is('api/*', 'terminal/*') || $request->expectsJson()) {
            return response()->json(['error' => ['code' => 'maintenance', 'message' => $message]], 503, ['Retry-After' => '600']);
        }

        return response()->view('maintenance', ['message' => $message], 503, ['Retry-After' => '600']);
    }
}
