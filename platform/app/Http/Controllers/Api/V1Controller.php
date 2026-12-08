<?php

namespace App\Http\Controllers\Api;

use App\Http\Api\ApiError;
use App\Http\Presenters\PaymentPresenter;
use App\Models\Currency;
use App\Models\Merchant;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentMonitor;
use App\Services\Payments\PaymentService;
use App\Services\Rates\RateService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Merchant API v1 (secret key): payments, rates and the account. */
class V1Controller
{
    private const IDEMPOTENCY_HOURS = 24;

    public function createPayment(Request $request, PaymentService $payments): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $payments) {
            $merchant = $this->merchant($request);
            $v = Validator::make($request->json()->all(), [
                'amount_jpy' => ['required', 'integer'],
                'currency' => ['nullable', 'string', 'max:10'],
                'mode' => ['nullable', Rule::in(['speed', 'normal', 'security'])],
                'platform_fee_payer' => ['nullable', Rule::in(['merchant', 'customer'])],
                'description' => ['nullable', 'string', 'max:255'],
                'order_id' => ['nullable', 'string', 'max:64'],
                'customer_email' => ['nullable', 'email:rfc', 'max:254'],
                'success_url' => ['nullable', 'url:http,https', 'max:2000'],
                'cancel_url' => ['nullable', 'url:http,https', 'max:2000'],
                'expires_in' => ['nullable', 'integer'],
                'metadata' => ['nullable', 'array', 'max:50'],
                'metadata.*' => ['nullable', 'string', 'max:500'],
            ], [], ['amount_jpy' => 'amount_jpy']);
            if ($v->fails()) {
                return ApiError::validation($v);
            }
            $data = $v->validated();
            foreach (array_keys($data['metadata'] ?? []) as $k) {
                if (! is_string($k) || mb_strlen($k) > 40) {
                    return ApiError::make('parameter_invalid', 'metadata のキーは40文字以内の文字列にしてください。', 400, 'metadata');
                }
            }
            if (isset($data['currency'])) {
                $data['currency'] = strtoupper($data['currency']);
            }
            $data['fee_payer'] = $data['platform_fee_payer'] ?? null;
            unset($data['platform_fee_payer']);
            try {
                // One transaction: a currency that cannot be priced leaves no half-made payment.
                $p = DB::transaction(fn () => $payments->create($merchant, array_filter($data, fn ($x) => $x !== null), 'api'));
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
        $q = Payment::where('merchant_id', $merchant->id);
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
                $id = Payment::where('merchant_id', $merchant->id)->where('public_id', $cursor)->value('id');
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

    public function rates(Request $request, RateService $rates): JsonResponse
    {
        $out = [];
        foreach ($this->currencies($this->merchant($request)) as $c) {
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
            'currencies' => $this->currencies($m)->pluck('code')->values(),
        ]);
    }

    /** API object: the shared Payment object plus what only merchants see through the API. */
    private function present(Payment $p, bool $withTransactions = true): array
    {
        return PaymentPresenter::present($p, $withTransactions) + [
            'channel' => $p->channel,
            'checkout_url' => in_array($p->channel, ['api', 'link', 'invoice', 'tag'], true) ? route('pay.show', $p) : null,
            'customer_email' => $p->customer_email,
            'success_url' => $p->success_url, 'cancel_url' => $p->cancel_url,
        ];
    }

    /**
     * Idempotency-Key: the same key returns the first result for 24 hours; the same key with
     * different parameters is refused. Server errors (5xx) are not kept, so they can be retried.
     */
    private function idempotent(Request $request, \Closure $run): JsonResponse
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
        DB::table('api_idempotency_keys')->where('created_at', '<', now()->subHours(self::IDEMPOTENCY_HOURS))->delete();
        $seen = DB::table('api_idempotency_keys')->where('merchant_id', $merchant->id)->where('idem_key', $key)->first();
        if ($seen) {
            return $seen->request_hash === $hash
                ? response()->json(json_decode($seen->response, true), $seen->status)->header('Idempotent-Replayed', 'true')
                : ApiError::make('idempotency_conflict', '同じ Idempotency-Key で、別の内容のリクエストが送られました。', 409);
        }
        $response = $run();
        if ($response->getStatusCode() < 500) {
            try {
                DB::table('api_idempotency_keys')->insert(['merchant_id' => $merchant->id, 'idem_key' => $key, 'request_hash' => $hash,
                    'status' => $response->getStatusCode(), 'response' => $response->getContent(), 'created_at' => now()]);
            } catch (UniqueConstraintViolationException) {
                // A concurrent request with the same key stored its result first.
            }
        }

        return $response;
    }

    private function merchant(Request $request): Merchant
    {
        return $request->attributes->get('merchant');
    }

    private function find(Request $request, string $id): ?Payment
    {
        return Payment::where('merchant_id', $this->merchant($request)->id)->where('public_id', $id)->first();
    }

    private function notFound(string $id): JsonResponse
    {
        return ApiError::make('resource_missing', "決済 {$id} は見つかりません。", 404, 'id');
    }

    /** Currencies the merchant can take now: enabled in the master and by the merchant, with a wallet. */
    private function currencies(Merchant $m)
    {
        return Currency::where('enabled', true)->whereIn('code', $m->enabled_currencies ?? [])->orderBy('sort')->get()
            ->filter(fn (Currency $c) => MerchantWallet::activeFor($m->id, $c->code) !== null)->values();
    }
}
