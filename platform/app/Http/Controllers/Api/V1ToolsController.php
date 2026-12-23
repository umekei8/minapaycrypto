<?php

namespace App\Http\Controllers\Api;

use App\Http\Api\ApiError;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Models\WebhookEvent;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentService;
use App\Services\Rates\RateService;
use App\Services\Webhooks\Deliverer;
use App\Support\ExactId;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Tools for merchants that build their own checkout and back office on the API:
 * quotes before a payment exists, updating a payment (currency, description, metadata), the payment QR as SVG,
 * sales summaries, and webhook delivery logs with redelivery.
 */
class V1ToolsController extends V1Controller
{
    /** GET /v1/quote?amount_jpy=…: the fee and the amount of every currency the merchant takes, before a payment exists. */
    public function quote(Request $request, RateService $rates): JsonResponse
    {
        $v = Validator::make($request->query(), [
            'amount_jpy' => ['required', 'integer', 'min:1', 'max:'.PaymentService::MAX_AMOUNT_JPY],
            'platform_fee_payer' => ['nullable', Rule::in(['merchant', 'customer'])],
        ]);
        if ($v->fails()) {
            return ApiError::validation($v);
        }
        $merchant = $this->merchant($request);
        $payer = $request->query('platform_fee_payer', $merchant->fee_payer);
        $q = PaymentService::quote((int) $request->query('amount_jpy'), $payer);
        $out = [];
        foreach ($this->currencies($this->merchant($request), $this->livemode($request)) as $c) {
            $r = $rates->current($c->code);
            $out[$c->code] = $r ? [
                'rate_jpy' => (string) PaymentService::appliedRate($r['rate'])->toScale(2, RoundingMode::HalfUp),
                'crypto_amount' => PaymentService::estimate($q['total_jpy'], $r['rate'], $c->decimals),
                'network' => $c->network,
            ] : null;
        }

        return response()->json([
            'object' => 'quote', 'amount_jpy' => (int) $request->query('amount_jpy'),
            'platform_fee' => ['payer' => $payer, 'amount_jpy' => $q['fee_jpy']], 'total_jpy' => $q['total_jpy'],
            'currencies' => (object) $out,
            'note' => 'crypto_amount is an estimate: the payment adds a few smallest units to tell transfers apart and locks the rate for 15 minutes.',
            'as_of' => now()->setTimezone('Asia/Tokyo')->toIso8601String(), 'livemode' => $this->livemode($request),
        ]);
    }

    /**
     * POST /v1/payments/{id}: description and metadata at any time (a metadata key set to null or "" is removed);
     * currency while the payment waits for one (requires_currency), which fixes the amount and the address.
     */
    public function update(Request $request, string $id, PaymentService $payments): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $id, $payments) {
            $p = $this->find($request, $id);
            if (! $p) {
                return $this->notFound($id);
            }
            $v = Validator::make($request->json()->all(), [
                'currency' => ['sometimes', 'string', 'max:10'],
                'description' => ['sometimes', 'nullable', 'string', 'max:255'],
                'metadata' => ['sometimes', 'nullable', 'array', 'max:50'],
                'metadata.*' => ['nullable', 'string', 'max:500'],
            ]);
            if ($v->fails()) {
                return ApiError::validation($v);
            }
            $data = $v->validated();
            if (! $data) {
                return ApiError::make('parameter_missing', 'currency・description・metadata のどれかを指定してください。', 400);
            }
            if ($error = $this->metadataError($data['metadata'] ?? null)) {
                return $error;
            }
            $attrs = [];
            if (array_key_exists('description', $data)) {
                $attrs['description'] = $data['description'];
            }
            if (array_key_exists('metadata', $data)) {
                $merged = array_merge($p->metadata ?? [], $data['metadata'] ?? []);
                $merged = array_filter($merged, fn ($x) => $x !== null && $x !== '');
                if (count($merged) > 50) {
                    return ApiError::make('parameter_invalid', 'metadata は50件までです。', 400, 'metadata');
                }
                $attrs['metadata'] = $merged ?: null;
            }
            try {
                $p = DB::transaction(function () use ($p, $attrs, $data, $payments) {
                    if ($attrs) {
                        $p->forceFill($attrs)->save();
                    }
                    if (isset($data['currency'])) {
                        $p = $payments->selectCurrency($p, strtoupper($data['currency']), 'api');
                    }

                    return $p;
                });
            } catch (PaymentException $e) {
                return ApiError::payment($e);
            }

            return response()->json($this->present($p->fresh()));
        });
    }

    /** GET /v1/payments/{id}/qr: the payment QR (payment_uri) as SVG, for a checkout of the merchant's own. */
    public function qr(Request $request, string $id): Response|JsonResponse
    {
        $p = $this->find($request, $id);
        if (! $p) {
            return $this->notFound($id);
        }
        $v = Validator::make($request->query(), ['size' => ['nullable', 'integer', 'min:120', 'max:1024'], 'margin' => ['nullable', 'integer', 'min:0', 'max:8']]);
        if ($v->fails()) {
            return ApiError::validation($v);
        }
        $uri = $this->present($p, false)['payment_uri'] ?? null;
        if (! $uri) {
            return ApiError::make('payment_unexpected_state', 'QRコードは、通貨を選んだ後（送金待ち）の決済で作れます。', 422);
        }
        $svg = (new Writer(new ImageRenderer(new RendererStyle((int) $request->query('size', 320), (int) $request->query('margin', 2)), new SvgImageBackEnd)))->writeString($uri);

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'private, max-age=60']);
    }

    /**
     * GET /v1/reports/summary?from=YYYY-MM-DD&to=YYYY-MM-DD&group_by=day|currency|none (Asia/Tokyo, at most 366 days):
     * completed payments (confirmed / overpaid) by the day they completed, with refunds recorded in the period.
     */
    public function summary(Request $request): JsonResponse
    {
        $v = Validator::make($request->query(), [
            'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group_by' => ['nullable', Rule::in(['day', 'currency', 'none'])],
        ]);
        if ($v->fails()) {
            return ApiError::validation($v);
        }
        $tz = 'Asia/Tokyo';
        $from = Carbon::parse($request->query('from'), $tz)->startOfDay();
        $to = Carbon::parse($request->query('to'), $tz)->addDay()->startOfDay();
        if ($from->diffInDays($to) > 366) {
            return ApiError::make('parameter_invalid', '期間は366日以内にしてください。', 400, 'to');
        }
        $group = $request->query('group_by', 'none');
        $rows = $this->scoped($request)->whereIn('status', ['confirmed', 'overpaid'])
            ->where('confirmed_at', '>=', $from)->where('confirmed_at', '<', $to)
            ->get(['currency', 'amount_jpy', 'total_jpy', 'fee_jpy', 'fee_payer', 'received_amount', 'confirmed_at']);
        $refunds = Refund::anyMode()->where('merchant_id', $this->merchant($request)->id)->where('livemode', $this->livemode($request))
            ->where('status', '!=', 'canceled')->where('created_at', '>=', $from)->where('created_at', '<', $to)->get();

        $sum = function ($set) {
            $crypto = [];
            foreach ($set as $p) {
                $crypto[$p->currency] = BigDecimal::of($crypto[$p->currency] ?? '0')->plus($p->received_amount ?? '0');
            }

            return [
                'count' => $set->count(),
                'amount_jpy' => (int) $set->sum('amount_jpy'),
                'total_jpy' => (int) $set->sum('total_jpy'),
                'platform_fee_jpy' => (int) $set->sum('fee_jpy'),
                'received' => (object) array_map(fn ($d) => (string) $d->strippedOfTrailingZeros(), $crypto),
            ];
        };
        $groups = match ($group) {
            'day' => $rows->groupBy(fn ($p) => $p->confirmed_at->copy()->setTimezone($tz)->format('Y-m-d'))->sortKeys()
                ->map(fn ($set, $day) => ['date' => $day] + $sum($set))->values(),
            'currency' => $rows->groupBy('currency')->sortKeys()->map(fn ($set, $c) => ['currency' => $c] + $sum($set))->values(),
            default => null,
        };

        return response()->json(array_filter([
            'object' => 'report.summary', 'from' => $from->format('Y-m-d'), 'to' => $to->copy()->subDay()->format('Y-m-d'), 'timezone' => $tz,
            'totals' => $sum($rows),
            'refunds' => ['count' => $refunds->count(), 'amount_jpy' => (int) $refunds->sum('amount_jpy')],
            'group_by' => $group, 'groups' => $groups, 'livemode' => $this->livemode($request),
        ], fn ($x) => $x !== null));
    }

    /** GET /v1/webhook_endpoints/{id}/deliveries: what was sent and how the endpoint answered (no bodies are kept). */
    public function deliveries(Request $request, string $id): JsonResponse
    {
        $e = $this->endpointOf($request, $id);
        if (! $e) {
            return ApiError::make('resource_missing', "Webhook エンドポイント {$id} は見つかりません。", 404, 'id');
        }
        $v = Validator::make($request->query(), ['limit' => ['nullable', 'integer', 'min:1', 'max:100'], 'status' => ['nullable', Rule::in(['pending', 'succeeded', 'failed'])]]);
        if ($v->fails()) {
            return ApiError::validation($v);
        }
        $limit = (int) $request->query('limit', 20);
        $rows = WebhookDelivery::with('event:id,public_id,type')->where('webhook_endpoint_id', $e->id)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))->orderByDesc('id')->limit($limit + 1)->get();

        return response()->json(['object' => 'list', 'data' => $rows->take($limit)->map(fn ($d) => $this->deliveryObject($d))->values(),
            'has_more' => $rows->count() > $limit, 'url' => "/v1/webhook_endpoints/{$id}/deliveries"]);
    }

    /** POST /v1/events/{id}/redeliver: sends the event again now, to every endpoint it went to (or {"endpoint": "we_…"}). */
    public function redeliver(Request $request, string $id, Deliverer $deliverer): JsonResponse
    {
        $event = ExactId::check(WebhookEvent::where('merchant_id', $this->merchant($request)->id)->where('livemode', $this->livemode($request))
            ->where('public_id', $id)->where('type', '!=', 'ping')->where('created_at', '>=', now()->subDays(WebhookEvent::KEEP_DAYS))->first(), $id);
        if (! $event) {
            return ApiError::make('resource_missing', "イベント {$id} は見つかりません。", 404, 'id');
        }
        $only = $request->json('endpoint');
        $q = WebhookDelivery::where('event_id', $event->id);
        if ($only !== null) {
            $e = is_string($only) ? $this->endpointOf($request, $only) : null;
            if (! $e) {
                return ApiError::make('resource_missing', 'endpoint に指定した Webhook エンドポイントが見つかりません。', 404, 'endpoint');
            }
            $q->where('webhook_endpoint_id', $e->id);
        }
        $deliveries = $q->get();
        if ($deliveries->isEmpty()) {
            return ApiError::make('invalid_state', 'このイベントの送信先がありません。', 422);
        }

        return response()->json(['object' => 'list', 'data' => $deliveries->map(fn ($d) => $this->deliveryObject($deliverer->attempt($d, true)))->values(), 'has_more' => false]);
    }

    private function deliveryObject(WebhookDelivery $d): array
    {
        $t = fn ($x) => $x?->copy()->setTimezone('Asia/Tokyo')->toIso8601String();

        return [
            'id' => 'whd_'.$d->id, 'object' => 'webhook_delivery', 'event' => $d->event?->public_id, 'type' => $d->event?->type,
            'status' => $d->status, 'attempts' => (int) $d->attempts, 'response_status' => $d->response_status,
            'error' => $d->error, 'duration_ms' => $d->duration_ms, 'last_attempt_at' => $t($d->last_attempt_at),
            'next_attempt_at' => $d->status === 'pending' ? $t($d->next_attempt_at) : null, 'created' => $t($d->created_at),
        ];
    }

    private function endpointOf(Request $request, string $id): ?WebhookEndpoint
    {
        return ExactId::check(WebhookEndpoint::where('merchant_id', $this->merchant($request)->id)->where('livemode', $this->livemode($request))->where('public_id', $id)->first(), $id);
    }
}
