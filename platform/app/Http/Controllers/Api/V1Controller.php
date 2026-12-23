<?php

namespace App\Http\Controllers\Api;

use App\Http\Api\ApiError;
use App\Http\Api\NotBoolean;
use App\Http\Presenters\PaymentPresenter;
use App\Models\Currency;
use App\Models\Merchant;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\WebhookEvent;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentMonitor;
use App\Services\Payments\PaymentService;
use App\Services\Payments\TestPayments;
use App\Services\Rates\RateService;
use App\Support\ExactId;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Merchant API v1 (secret key): payments, rates and the account. */
class V1Controller
{
    private const IDEMPOTENCY_HOURS = 24;

    private const IDEMPOTENCY_STALE_SECONDS = 120;

    public function createPayment(Request $request, PaymentService $payments): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $payments) {
            $merchant = $this->merchant($request);
            $v = Validator::make($request->json()->all(), [
                'amount_jpy' => ['required', 'integer', new NotBoolean],
                'currency' => ['nullable', 'string', 'max:10'],
                'mode' => ['nullable', Rule::in(['speed', 'normal', 'security'])],
                'platform_fee_payer' => ['nullable', Rule::in(['merchant', 'customer'])],
                'description' => ['nullable', 'string', 'max:255'],
                'order_id' => ['nullable', 'string', 'max:64'],
                'customer_email' => ['nullable', 'email:rfc', 'max:254'],
                'success_url' => ['nullable', 'url:http,https', 'max:2000'],
                'cancel_url' => ['nullable', 'url:http,https', 'max:2000'],
                'expires_in' => ['nullable', 'integer', new NotBoolean],
                'metadata' => ['nullable', 'array', 'max:50'],
                'metadata.*' => ['nullable', 'string', 'max:500'],
            ], [], ['amount_jpy' => 'amount_jpy']);
            if ($v->fails()) {
                return ApiError::validation($v);
            }
            $data = $v->validated();
            if ($error = $this->metadataError($data['metadata'] ?? null)) {
                return $error;
            }
            if (isset($data['currency'])) {
                $data['currency'] = strtoupper($data['currency']);
            }
            $data['fee_payer'] = $data['platform_fee_payer'] ?? null;
            unset($data['platform_fee_payer']);
            try {
                // One transaction: a currency that cannot be priced leaves no half-made payment.
                $input = array_filter($data, fn ($x) => $x !== null) + ['livemode' => $this->livemode($request)];
                $p = DB::transaction(fn () => $payments->create($merchant, $input, 'api'));
            } catch (PaymentException $e) {
                return ApiError::payment($e);
            }

            return response()->json($this->present($p), 201);
        });
    }

    public function payment(Request $request, string $id, PaymentMonitor $monitor): JsonResponse
    {
        $p = $this->find($request, $id);
        if (! $p) {
            return $this->notFound($id);
        }
        if (in_array($p->status, PaymentMonitor::MONITORED, true)) {
            $p = $monitor->check($p, 'api', config('chains.on_demand_interval'));
        }

        return response()->json($this->present($p));
    }

    public function payments(Request $request): JsonResponse
    {
        $v = Validator::make($request->query(), [
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'status' => ['nullable', Rule::in(Payment::STATUSES)],
            'currency' => ['nullable', 'string', 'max:10'],
            'order_id' => ['nullable', 'string', 'max:64'],
            'starting_after' => ['nullable', 'string', 'max:32'], 'ending_before' => ['nullable', 'string', 'max:32'],
            'created' => ['nullable', 'array'], 'created.gte' => ['nullable', 'string'], 'created.lt' => ['nullable', 'string'],
        ]);
        if ($v->fails()) {
            return ApiError::validation($v);
        }
        $merchant = $this->merchant($request);
        $limit = (int) $request->query('limit', 20);
        $q = $this->scoped($request);
        foreach (['status', 'order_id'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }
        if ($request->filled('currency')) {
            $q->where('currency', strtoupper($request->query('currency')));
        }
        foreach (['gte' => '>=', 'lt' => '<'] as $k => $op) {
            if ($t = $request->input("created.$k")) {
                try {
                    $at = ctype_digit((string) $t) ? Carbon::createFromTimestamp((int) $t) : Carbon::parse($t);
                    // Stored times are app-local (Asia/Tokyo): compare in the same zone.
                    $q->where('created_at', $op, $at->setTimezone(config('app.timezone')));
                } catch (\Throwable) {
                    return ApiError::make('parameter_invalid', "created[$k] は Unix 秒または ISO 8601 で指定してください。", 400, "created[$k]");
                }
            }
        }
        $before = $request->query('ending_before');
        foreach (['starting_after' => $request->query('starting_after'), 'ending_before' => $before] as $param => $cursor) {
            if ($cursor) {
                $id = $this->scoped($request)->where('public_id', $cursor)->value('id');
                if (! $id) {
                    return ApiError::make('resource_missing', "$param に指定した決済が見つかりません。", 404, $param);
                }
                $q->where('id', $param === 'starting_after' ? '<' : '>', $id);
            }
        }
        // Newest first; ending_before walks back towards newer ones.
        $rows = $q->orderBy('id', $before ? 'asc' : 'desc')->limit($limit + 1)->get();
        $page = $rows->take($limit);

        return response()->json([
            'object' => 'list',
            'data' => ($before ? $page->reverse() : $page)->map(fn ($p) => $this->present($p, false))->values(),
            'has_more' => $rows->count() > $limit,
            'url' => '/v1/payments',
        ]);
    }

    public function cancelPayment(Request $request, string $id, PaymentService $payments): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $id, $payments) {
            $p = $this->find($request, $id);
            if (! $p) {
                return $this->notFound($id);
            }
            try {
                return response()->json($this->present($payments->cancel($p, 'api')));
            } catch (PaymentException $e) {
                return $e->errorCode === 'invalid_state'
                    ? ApiError::make('payment_not_cancelable', $e->getMessage(), 422) : ApiError::payment($e);
            }
        });
    }

    /** Events of the last 30 days in the key's mode, newest first (the same bodies webhooks send). */
    public function events(Request $request): JsonResponse
    {
        $v = Validator::make($request->query(), [
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'], 'type' => ['nullable', 'string', 'max:64'],
            'starting_after' => ['nullable', 'string', 'max:32'],
        ]);
        if ($v->fails()) {
            return ApiError::validation($v);
        }
        $limit = (int) $request->query('limit', 20);
        $q = $this->scopedEvents($request);
        if ($request->filled('type')) {
            $q->where('type', $request->query('type'));
        }
        if ($cursor = $request->query('starting_after')) {
            $id = $this->scopedEvents($request)->where('public_id', $cursor)->value('id');
            if (! $id) {
                return ApiError::make('resource_missing', 'starting_after に指定したイベントが見つかりません。', 404, 'starting_after');
            }
            $q->where('id', '<', $id);
        }
        $rows = $q->orderByDesc('id')->limit($limit + 1)->get();

        return response()->json(['object' => 'list', 'data' => $rows->take($limit)->map(fn ($e) => $e->body())->values(),
            'has_more' => $rows->count() > $limit, 'url' => '/v1/events']);
    }

    public function event(Request $request, string $id): JsonResponse
    {
        $e = ExactId::check($this->scopedEvents($request)->where('public_id', $id)->first(), $id);

        return $e ? response()->json($e->body()) : ApiError::make('resource_missing', "イベント {$id} は見つかりません。", 404, 'id');
    }

    /** Test mode only: POST /v1/test/payments/{id}/detect|confirm|expire|delay. */
    public function testPayment(Request $request, string $id, string $action, TestPayments $tests): JsonResponse
    {
        if ($this->livemode($request)) {
            return ApiError::make('livemode_not_allowed', 'テスト操作はテストキー（sk_test_）でだけ使えます。', 400);
        }
        $p = $this->find($request, $id);
        if (! $p) {
            return $this->notFound($id);
        }
        $amount = $request->json('amount');
        if ($amount !== null && ! is_string($amount) && ! is_int($amount)) {
            return ApiError::make('parameter_invalid', 'amount は数値の文字列で指定してください（例 "0.0001"）。', 400, 'amount');
        }
        try {
            $p = match ($action) {
                'detect' => $tests->detect($p, $amount === null ? null : (string) $amount, 'api'),
                'confirm' => $tests->confirm($p, 'api'),
                'expire' => $tests->expire($p, 'api'),
                'delay' => $tests->delay($p),
                'fail' => $tests->fail($p, 'api'),
            };
        } catch (PaymentException $e) {
            return ApiError::payment($e);
        }

        return response()->json($this->present($p->fresh()));
    }

    public function rates(Request $request, RateService $rates): JsonResponse
    {
        $out = [];
        foreach ($this->currencies($this->merchant($request), $this->livemode($request)) as $c) {
            $r = $rates->current($c->code);
            $out[$c->code] = $r ? ['rate_jpy' => $r['rate'], 'sources' => $r['sources']] : null;
        }

        return response()->json(['object' => 'rate_set', 'base' => 'JPY', 'rates' => $out, 'as_of' => now()->setTimezone('Asia/Tokyo')->toIso8601String()]);
    }

    public function account(Request $request): JsonResponse
    {
        $m = $this->merchant($request);

        return response()->json([
            'object' => 'account', 'id' => $m->code, 'store_name' => $m->store_name, 'status' => $m->status,
            'mode' => $m->payment_mode, 'platform_fee_payer' => $m->fee_payer,
            'currencies' => $this->currencies($m, $this->livemode($request))->pluck('code')->values(),
            'livemode' => $this->livemode($request),
        ]);
    }

    protected function present(Payment $p, bool $withTransactions = true): array
    {
        return PaymentPresenter::merchant($p, $withTransactions);
    }

    /**
     * Idempotency-Key: the same key returns the first result for 24 hours; the same key with
     * different parameters is refused. Server errors (5xx) are not kept, so they can be retried.
     *
     * The key is reserved (status 0) before the request runs, so a retry that arrives while the
     * first request is still running gets 409 idempotency_key_in_use instead of running twice.
     * Stored responses are encrypted: some carry secrets (a webhook endpoint's signing secret).
     */
    protected function idempotent(Request $request, \Closure $run): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        if ($key === null || $key === '') {
            return $run();
        }
        if (mb_strlen($key) > 255) {
            return ApiError::make('parameter_invalid', 'Idempotency-Key は255文字以内にしてください。', 400);
        }
        $merchant = $this->merchant($request);
        $hash = hash('sha256', $request->method().' '.$request->path().' '.$request->getContent());
        // Test and live keys never share idempotency records.
        $key = ($this->livemode($request) ? 'live:' : 'test:').hash('sha256', $key);
        $table = fn () => DB::table('api_idempotency_keys');
        $mine = fn () => $table()->where('merchant_id', $merchant->id)->where('idem_key', $key);
        $table()->where('created_at', '<', now()->subHours(self::IDEMPOTENCY_HOURS))->delete();
        // A reservation whose request died (fatal error, killed worker) frees the key after a while.
        $mine()->where('status', 0)->where('created_at', '<', now()->subSeconds(self::IDEMPOTENCY_STALE_SECONDS))->delete();
        try {
            $table()->insert(['merchant_id' => $merchant->id, 'idem_key' => $key, 'request_hash' => $hash,
                'status' => 0, 'response' => '', 'created_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return $this->replay($mine()->first(), $hash);
        }
        try {
            $response = $run();
        } catch (\Throwable $e) {
            $mine()->delete();
            throw $e;
        }
        if ($response->getStatusCode() < 500) {
            $mine()->update(['status' => $response->getStatusCode(), 'response' => Crypt::encryptString((string) $response->getContent())]);
        } else {
            $mine()->delete();
        }

        return $response;
    }

    private function replay(?object $seen, string $hash): JsonResponse
    {
        if ($seen && $seen->request_hash !== $hash) {
            return ApiError::make('idempotency_conflict', '同じ Idempotency-Key で、別の内容のリクエストが送られました。', 409);
        }
        if (! $seen || (int) $seen->status === 0) {
            return ApiError::make('idempotency_key_in_use', '同じ Idempotency-Key のリクエストを処理中です。少し待ってから再試行してください。', 409);
        }
        try {
            $body = Crypt::decryptString($seen->response);
        } catch (DecryptException) {
            $body = $seen->response;   // stored before responses were encrypted
        }

        return response()->json(json_decode($body, true), (int) $seen->status)->header('Idempotent-Replayed', 'true');
    }

    protected function merchant(Request $request): Merchant
    {
        return $request->attributes->get('merchant');
    }

    /** metadata: at most 50 keys of up to 40 characters (values are checked by the validator). */
    protected function metadataError(?array $metadata): ?JsonResponse
    {
        foreach (array_keys($metadata ?? []) as $k) {
            if (! is_string($k) || mb_strlen($k) > 40) {
                return ApiError::make('parameter_invalid', 'metadata のキーは40文字以内の文字列にしてください。', 400, 'metadata');
            }
        }

        return null;
    }

    protected function livemode(Request $request): bool
    {
        return (bool) $request->attributes->get('livemode', true);
    }

    /** The merchant's payments in the key's mode (a test key sees test payments only, and the reverse). */
    protected function scoped(Request $request)
    {
        return Payment::anyMode()->where('merchant_id', $this->merchant($request)->id)->where('livemode', $this->livemode($request));
    }

    private function scopedEvents(Request $request)
    {
        return WebhookEvent::where('merchant_id', $this->merchant($request)->id)->where('livemode', $this->livemode($request))
            ->where('type', '!=', 'ping')->where('created_at', '>=', now()->subDays(WebhookEvent::KEEP_DAYS));
    }

    protected function find(Request $request, string $id): ?Payment
    {
        return ExactId::check($this->scoped($request)->where('public_id', $id)->first(), $id);
    }

    protected function notFound(string $id): JsonResponse
    {
        return ApiError::make('resource_missing', "決済 {$id} は見つかりません。", 404, 'id');
    }

    /** Currencies the merchant can take now: enabled in the master and by the merchant, with a wallet (not needed in test mode). */
    protected function currencies(Merchant $m, bool $livemode = true)
    {
        return Currency::where('enabled', true)->whereIn('code', $m->enabled_currencies ?? [])->orderBy('sort')->get()
            ->filter(fn (Currency $c) => ! $livemode || MerchantWallet::activeFor($m->id, $c->code) !== null)->values();
    }
}
