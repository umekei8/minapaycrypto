<?php

namespace App\Services\Webhooks;

use App\Mail\WebhookDisabledMail;
use App\Models\MerchantUser;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Sends webhook deliveries: signed POST, 10 seconds, no redirects, public addresses only (the
 * resolved IP is pinned, so DNS cannot be switched to an internal address between check and send).
 * Failures are retried on a schedule (16 attempts, about 3 days); an endpoint failing for 5 days
 * is disabled and its owners are told by mail.
 */
class Deliverer
{
    public const TIMEOUT = 10;

    public const DISABLE_AFTER_DAYS = 5;

    /** @var list<int> */
    private array $pending = [];

    private bool $hooked = false;

    public function __construct(private HostResolver $resolver) {}

    /**
     * First attempt right after the response has gone to the client (or at the end of a cron run).
     * When the server cannot finish the response early, the every-minute cron sends instead, so a
     * customer's page never waits for a merchant's server.
     */
    public function soon(array $ids): void
    {
        if (! config('webhooks.send_after_response', true)) {
            return;
        }
        if (! app()->runningInConsole() && ! function_exists('fastcgi_finish_request') && ! function_exists('litespeed_finish_request')) {
            return;
        }
        array_push($this->pending, ...$ids);
        if (! $this->hooked) {
            $this->hooked = true;
            app()->terminating(function () {
                $ids = $this->pending;
                $this->pending = [];
                $this->hooked = false;
                WebhookDelivery::whereIn('id', $ids)->get()->each(fn ($d) => $this->attempt($d));
            });
        }
    }

    /** Cron: deliveries whose time has come. */
    public function runDue(int $limit = 50): int
    {
        $due = WebhookDelivery::where('status', 'pending')->where('next_attempt_at', '<=', now())->orderBy('next_attempt_at')->limit($limit)->get();
        $due->each(fn ($d) => $this->attempt($d));

        return $due->count();
    }

    /** One attempt. $manual: the merchant pressed 「再送」 (works on failed deliveries too, no new schedule). */
    public function attempt(WebhookDelivery $d, bool $manual = false): WebhookDelivery
    {
        // Claim it, so the cron and an after-response send never post the same delivery at once.
        $claimed = WebhookDelivery::whereKey($d->id)->where(fn ($q) => $q->whereNull('locked_until')->orWhere('locked_until', '<', now()))
            ->when(! $manual, fn ($q) => $q->where('status', 'pending'))
            ->update(['locked_until' => now()->addMinutes(2)]);
        if (! $claimed) {
            return $d->fresh();
        }
        $d = $d->fresh(['event', 'endpoint']);
        $endpoint = $d->endpoint;
        if ($endpoint->disabled_at !== null && ! $manual) {
            $d->update(['status' => 'failed', 'error' => 'endpoint_disabled', 'locked_until' => null, 'next_attempt_at' => null]);

            return $d;
        }

        [$ok, $status, $error, $ms] = $this->post($endpoint, $d->event->payload);
        $attempts = $d->attempts + 1;
        $values = ['attempts' => $attempts, 'last_attempt_at' => now(), 'response_status' => $status, 'error' => $error,
            'duration_ms' => $ms, 'locked_until' => null];
        if ($ok) {
            $d->update($values + ['status' => 'succeeded', 'next_attempt_at' => null]);
            if ($endpoint->failing_since !== null) {
                $endpoint->update(['failing_since' => null]);
            }

            return $d;
        }
        $wait = WebhookDelivery::RETRY_MINUTES[$attempts - 1] ?? null;
        $retry = $d->event->type !== 'ping' && (! $manual || $d->status === 'pending');
        $d->update($values + ($retry && $wait !== null
            ? ['status' => 'pending', 'next_attempt_at' => now()->addMinutes($wait)]
            : ['status' => 'failed', 'next_attempt_at' => null]));
        $this->failed($endpoint);

        return $d;
    }

    /** Signature: v1 = HMAC-SHA256(secret, "{t}.{body}"), one v1 per signing secret. */
    public static function signature(WebhookEndpoint $endpoint, string $body, int $t): string
    {
        return 't='.$t.collect($endpoint->signingSecrets())->map(fn ($s) => ',v1='.hash_hmac('sha256', $t.'.'.$body, $s))->implode('');
    }

    /** @return array{0: bool, 1: ?int, 2: ?string, 3: ?int} ok, HTTP status, error, milliseconds */
    private function post(WebhookEndpoint $endpoint, string $body): array
    {
        $parts = parse_url($endpoint->url);
        $host = trim($parts['host'] ?? '', '[]');
        $port = $parts['port'] ?? 443;
        $ips = $host !== '' && ($parts['scheme'] ?? '') === 'https' ? $this->resolver->resolve($host) : [];
        if (! $ips) {
            return [false, null, 'dns', null];
        }
        if (collect($ips)->contains(fn ($ip) => ! HostResolver::isPublic($ip))) {
            return [false, null, 'blocked_address', null];
        }
        $ip = collect($ips)->first(fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) ?? $ips[0];
        $pin = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '['.$ip.']' : $ip;
        $start = hrtime(true);
        try {
            $response = Http::withHeaders([
                'MinaPay-Signature' => self::signature($endpoint, $body, now()->timestamp),
                'User-Agent' => 'MinaPay-Webhooks/1.0',
            ])->withBody($body, 'application/json')->timeout(self::TIMEOUT)->connectTimeout(5)
                ->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$pin}"]]])
                ->post($endpoint->url);
            $ms = intdiv(hrtime(true) - $start, 1_000_000);

            return $response->successful() ? [true, $response->status(), null, $ms] : [false, $response->status(), 'http_status', $ms];
        } catch (ConnectionException $e) {
            $ms = intdiv(hrtime(true) - $start, 1_000_000);

            return [false, null, str_contains(strtolower($e->getMessage()), 'timed out') ? 'timeout' : 'connection', $ms];
        } catch (\Throwable $e) {
            Log::warning('Webhook send error: '.class_basename($e));

            return [false, null, 'connection', null];
        }
    }

    private function failed(WebhookEndpoint $endpoint): void
    {
        $endpoint->refresh();
        if ($endpoint->failing_since === null) {
            $endpoint->update(['failing_since' => now()]);

            return;
        }
        if ($endpoint->disabled_at === null && $endpoint->failing_since->lte(now()->subDays(self::DISABLE_AFTER_DAYS))) {
            $endpoint->update(['disabled_at' => now(), 'disabled_reason' => 'failing']);
            foreach (MerchantUser::where('merchant_id', $endpoint->merchant_id)->where('role', 'owner')->where('status', 'active')->get() as $owner) {
                Mail::to($owner->email)->send(new WebhookDisabledMail($endpoint, $owner->name));
            }
        }
    }
}
