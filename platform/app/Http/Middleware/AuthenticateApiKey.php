<?php

namespace App\Http\Middleware;

use App\Http\Api\ApiError;
use App\Models\ApiKey;
use App\Models\ApiRequest;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Merchant API: Bearer secret key. Adds Request-Id to every response, limits requests per
 * merchant, enforces the key's optional IP allowlist and keeps a log (method, path, status; never bodies) for the merchant's API page.
 */
class AuthenticateApiKey
{
    public const PER_SECOND = 100;

    public const TEST_PER_SECOND = 25;

    public function handle(Request $request, Closure $next): Response
    {
        $requestId = 'req_'.Str::random(20);
        $key = $request->bearerToken() ? ApiKey::findUsable($request->bearerToken()) : null;
        if (! $key) {
            return $this->tag(ApiError::make('invalid_api_key', 'APIキーがない、または無効です。Authorization: Bearer sk_live_…（テストは sk_test_…）を付けてください。', 401), $requestId);
        }
        $merchant = $key->merchant;
        $limiter = 'api:'.$merchant->id.($key->livemode ? '' : ':test');
        $max = $key->livemode ? self::PER_SECOND : self::TEST_PER_SECOND;
        if (RateLimiter::tooManyAttempts($limiter, $max)) {
            $response = ApiError::make('rate_limited', '回数制限を超えました。少し待ってから再試行してください。', 429);
        } elseif (! $key->allowsIp($request->ip())) {
            $response = ApiError::make('ip_not_allowed', 'このAPIキーは、登録されたIPアドレスからだけ利用できます。加盟店管理画面の「API・開発者」で許可するIPアドレスを確認してください。', 403);
        } elseif (! $merchant->isActive()) {
            $response = ApiError::make('merchant_suspended', 'この加盟店は現在停止中のため、APIを利用できません。', 403);
        } else {
            RateLimiter::hit($limiter, 1);
            if (! $key->last_used_at || $key->last_used_at->lt(now()->subMinute())) {
                $key->forceFill(['last_used_at' => now()])->save();
            }
            $request->attributes->set('merchant', $merchant);
            $request->attributes->set('api_key', $key);
            $request->attributes->set('livemode', $key->livemode);
            $response = $next($request);
        }
        $error = $response->getStatusCode() >= 400 ? (json_decode((string) $response->getContent(), true)['error']['code'] ?? null) : null;
        ApiRequest::create([
            'merchant_id' => $merchant->id, 'api_key_id' => $key->id, 'livemode' => $key->livemode, 'request_id' => $requestId, 'method' => $request->method(),
            'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 255), 'status' => $response->getStatusCode(),
            'error_code' => is_string($error) ? mb_substr($error, 0, 64) : null, 'ip' => $request->ip(), 'created_at' => now(),
        ]);

        $response->headers->set('X-RateLimit-Limit', (string) $max);
        $response->headers->set('X-RateLimit-Remaining', (string) max(0, RateLimiter::remaining($limiter, $max)));
        if ($response->getStatusCode() === 429) {
            $response->headers->set('Retry-After', (string) max(1, RateLimiter::availableIn($limiter)));
        }

        return $this->tag($response, $requestId);
    }

    private function tag(Response $response, string $requestId): Response
    {
        $response->headers->set('Request-Id', $requestId);

        return $response;
    }
}
