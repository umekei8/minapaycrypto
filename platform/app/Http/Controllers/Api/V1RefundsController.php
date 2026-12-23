<?php

namespace App\Http\Controllers\Api;

use App\Http\Api\ApiError;
use App\Http\Api\NotBoolean;
use App\Http\Presenters\RefundPresenter;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Payments\PaymentException;
use App\Services\Payments\RefundRecords;
use App\Services\Wallets\AddressValidator;
use App\Support\Chains;
use App\Support\ExactId;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Refund records through the API. The platform never sends money: the merchant refunds by itself
 * and records it here, which updates the payment's refund_status (same rules as the portal).
 */
class V1RefundsController extends V1Controller
{
    private const COINS = Chains::ALL;

    public function store(Request $request, string $id, RefundRecords $records, AddressValidator $addresses): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $id, $records, $addresses) {
            $p = $this->find($request, $id);
            if (! $p) {
                return $this->notFound($id);
            }
            $in = $request->json()->all();
            $v = Validator::make($in, $this->rules(true, $this->livemode($request)) + [
                'method' => ['required', Rule::in(array_unique(array_values(RefundPresenter::METHOD)))],
                'crypto.currency' => ['nullable', 'required_if:method,crypto', Rule::in(self::COINS)],
                'crypto.amount' => ['nullable', 'required_if:method,crypto', 'string', 'regex:/^\d+(\.\d+)?$/'],
            ]);
            if ($v->fails()) {
                return ApiError::validation($v);
            }
            $data = $v->validated();
            if ($error = $this->metadataError($data['metadata'] ?? null)) {
                return $error;
            }
            $method = $data['method'];
            $columns = [
                'scope' => (int) $data['amount_jpy'] >= $p->total_jpy ? 'full' : 'partial',
                'amount_jpy' => (int) $data['amount_jpy'],
                'reason' => array_flip(RefundPresenter::REASON)[$data['reason'] ?? 'requested_by_customer'],
                'method' => $method === 'crypto' ? ($data['crypto']['currency'] === $p->currency ? 'crypto_same' : 'crypto_other')
                    : array_search($method, RefundPresenter::METHOD, true),
                'status' => array_flip(RefundPresenter::STATUS)[$data['status'] ?? 'succeeded'],
                'memo' => $data['memo'] ?? null, 'metadata' => $data['metadata'] ?? null,
                'notify_customer' => (bool) ($data['notify_customer'] ?? false),
            ] + $this->crypto($method === 'crypto' ? ($data['crypto'] ?? []) : null);
            if ($error = $this->cryptoError($columns, $addresses)) {
                return $error;
            }
            $columns['refunded_at'] = $columns['status'] === 'done' ? ($data['refunded_at'] ?? now()->toDateString()) : null;
            try {
                $refund = $records->create($p, $columns, $request->attributes->get('api_key'));
            } catch (PaymentException $e) {
                return ApiError::payment($e);
            }

            return response()->json(RefundPresenter::present($refund), 201);
        });
    }

    public function index(Request $request, ?string $id = null): JsonResponse
    {
        $v = Validator::make($request->query(), [
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'], 'payment' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', Rule::in(RefundPresenter::STATUS)], 'method' => ['nullable', Rule::in(array_unique(array_values(RefundPresenter::METHOD)))],
            'starting_after' => ['nullable', 'string', 'max:32'],
        ]);
        if ($v->fails()) {
            return ApiError::validation($v);
        }
        $q = $this->refunds($request);
        if ($paymentId = $id ?? $request->query('payment')) {
            $p = $this->find($request, $paymentId);
            if (! $p) {
                return $this->notFound($paymentId);
            }
            $q->where('payment_id', $p->id);
        }
        if ($request->filled('status')) {
            $q->where('status', array_flip(RefundPresenter::STATUS)[$request->query('status')]);
        }
        if ($request->filled('method')) {
            $q->whereIn('method', array_keys(RefundPresenter::METHOD, $request->query('method'), true));
        }
        if ($cursor = $request->query('starting_after')) {
            $after = $this->refunds($request)->where('public_id', $cursor)->value('id');
            if (! $after) {
                return ApiError::make('resource_missing', 'starting_after に指定した返金記録が見つかりません。', 404, 'starting_after');
            }
            $q->where('id', '<', $after);
        }
        $limit = (int) $request->query('limit', 20);
        $rows = $q->with('payment')->orderByDesc('id')->limit($limit + 1)->get();

        return response()->json(['object' => 'list', 'data' => $rows->take($limit)->map(fn ($r) => RefundPresenter::present($r))->values(),
            'has_more' => $rows->count() > $limit, 'url' => $id ? "/v1/payments/{$id}/refunds" : '/v1/refunds']);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $r = ExactId::check($this->refunds($request)->where('public_id', $id)->first(), $id);

        return $r ? response()->json(RefundPresenter::present($r)) : $this->missing($id);
    }

    /** Change status, amount, crypto details, reason, memo, refunded_at or metadata (the method stays). */
    public function update(Request $request, string $id, RefundRecords $records, AddressValidator $addresses): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $id, $records, $addresses) {
            $r = ExactId::check($this->refunds($request)->where('public_id', $id)->first(), $id);
            if (! $r) {
                return $this->missing($id);
            }
            $in = $request->json()->all();
            if (array_key_exists('method', $in)) {
                return ApiError::make('parameter_invalid', '返金方法は変更できません。記録を取り消して、記録し直してください。', 400, 'method');
            }
            $v = Validator::make($in, $this->rules(false, $this->livemode($request)) + [
                'crypto.currency' => ['nullable', Rule::in(self::COINS)],
                'crypto.amount' => ['nullable', 'string', 'regex:/^\d+(\.\d+)?$/'],
            ]);
            if ($v->fails()) {
                return ApiError::validation($v);
            }
            $data = $v->validated();
            if ($error = $this->metadataError($data['metadata'] ?? null)) {
                return $error;
            }
            if (isset($data['crypto']) && ! $r->isCrypto()) {
                return ApiError::make('parameter_invalid', 'crypto は返金方法が crypto の記録にだけ指定できます。', 400, 'crypto');
            }
            $p = $r->payment;
            $columns = [];
            if (isset($data['amount_jpy'])) {
                $columns['amount_jpy'] = (int) $data['amount_jpy'];
                $columns['scope'] = $columns['amount_jpy'] >= $p->total_jpy ? 'full' : 'partial';
            }
            if (isset($data['reason'])) {
                $columns['reason'] = array_flip(RefundPresenter::REASON)[$data['reason']];
            }
            if (isset($data['notify_customer'])) {
                $columns['notify_customer'] = (bool) $data['notify_customer'];
            }
            foreach (['memo', 'metadata'] as $k) {
                if (array_key_exists($k, $data)) {
                    $columns[$k] = $data[$k];
                }
            }
            if (isset($data['crypto'])) {
                $merged = array_filter([
                    'currency' => $r->currency, 'amount' => $r->crypto_amount !== null ? (string) $r->crypto_amount : null,
                    'to_address' => $r->to_address, 'tx_hash' => $r->tx_hash,
                ], fn ($x) => $x !== null);
                $columns += $this->crypto(array_merge($merged, $data['crypto']));
                $columns['method'] = $columns['currency'] === $p->currency ? 'crypto_same' : 'crypto_other';
                if ($error = $this->cryptoError($columns, $addresses)) {
                    return $error;
                }
            }
            $status = isset($data['status']) ? array_flip(RefundPresenter::STATUS)[$data['status']] : $r->status;
            $columns['status'] = $status;
            $columns['refunded_at'] = $status === 'done' ? ($data['refunded_at'] ?? $r->refunded_at?->toDateString() ?? now()->toDateString()) : null;
            try {
                $r = $records->update($r, $columns, $request->attributes->get('api_key'));
            } catch (PaymentException $e) {
                return ApiError::payment($e);
            }

            return response()->json(RefundPresenter::present($r));
        });
    }

    public function cancel(Request $request, string $id, RefundRecords $records): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $id, $records) {
            $r = ExactId::check($this->refunds($request)->where('public_id', $id)->first(), $id);
            if (! $r) {
                return $this->missing($id);
            }
            $v = Validator::make($request->json()->all(), ['cancellation_reason' => ['required', 'string', 'max:255']]);
            if ($v->fails()) {
                return ApiError::validation($v);
            }
            try {
                $r = $records->cancel($r, $v->validated()['cancellation_reason'], $request->attributes->get('api_key'));
            } catch (PaymentException $e) {
                return ApiError::payment($e);
            }

            return response()->json(RefundPresenter::present($r));
        });
    }

    /** Test-mode hashes may start with test_ok_ / test_ng_ to choose the check's result. */
    private function rules(bool $creating, bool $live): array
    {
        return [
            'amount_jpy' => [$creating ? 'required' : 'nullable', 'integer', new NotBoolean, 'min:1', 'max:10000000'],
            'status' => ['nullable', Rule::in(['pending', 'succeeded'])],
            'reason' => ['nullable', Rule::in(array_values(RefundPresenter::REASON))],
            'memo' => ['nullable', 'string', 'max:2000'],
            'notify_customer' => ['nullable', 'boolean'],
            'refunded_at' => ['bail', 'nullable', 'string', 'date', 'before_or_equal:today'],
            'metadata' => ['nullable', 'array', 'max:50'], 'metadata.*' => ['nullable', 'string', 'max:500'],
            'crypto' => ['nullable', 'array'],
            'crypto.to_address' => ['nullable', 'string', 'max:128'],
            'crypto.tx_hash' => ['nullable', 'string', 'max:128', $live ? 'regex:/^[0-9A-Za-z]+$/' : 'regex:/^(test_(ok|ng)_)?[0-9A-Za-z]+$/'],
        ];
    }

    /** API crypto object → columns (null: not a crypto refund). */
    private function crypto(?array $c): array
    {
        if ($c === null) {
            return ['currency' => null, 'crypto_amount' => null, 'to_address' => null, 'tx_hash' => null];
        }

        return [
            'currency' => $c['currency'] ?? null,
            'crypto_amount' => isset($c['amount']) ? (string) BigDecimal::of($c['amount']) : null,
            'to_address' => isset($c['to_address']) ? trim($c['to_address']) : null,
            'tx_hash' => $c['tx_hash'] ?? null,
        ];
    }

    private function cryptoError(array $columns, AddressValidator $addresses): ?JsonResponse
    {
        if ($columns['crypto_amount'] !== null && ! BigDecimal::of($columns['crypto_amount'])->isPositive()) {
            return ApiError::make('parameter_invalid', 'crypto.amount は0より大きい数量にしてください。', 400, 'crypto.amount');
        }
        if ($columns['currency'] && $columns['to_address'] && ($error = $addresses->error($columns['currency'], $columns['to_address']))) {
            return ApiError::make('parameter_invalid', $error, 400, 'crypto.to_address');
        }

        return null;
    }

    private function refunds(Request $request)
    {
        return Refund::anyMode()->where('merchant_id', $this->merchant($request)->id)->where('livemode', $this->livemode($request));
    }

    private function missing(string $id): JsonResponse
    {
        return ApiError::make('resource_missing', "返金記録 {$id} は見つかりません。", 404, 'id');
    }
}
