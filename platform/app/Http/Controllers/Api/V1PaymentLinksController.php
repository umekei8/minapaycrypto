<?php

namespace App\Http\Controllers\Api;

use App\Http\Api\ApiError;
use App\Http\Api\NotBoolean;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\MerchantInvoice;
use App\Models\MerchantWallet;
use App\Models\PaymentLink;
use App\Services\Merchants\OnlineFees;
use App\Services\Payments\PaymentLinks;
use App\Services\Payments\PaymentService;
use App\Support\ExactId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
/**
 * Payment links (メールリンク決済) through the API: a fixed-price payment page, once or reusable.
 * Same links as the portal's; test keys make test links whose payments use no chain and no mail.
 */
use Illuminate\Validation\Rule;
use Throwable;

class V1PaymentLinksController extends V1Controller
{
    /** Without expires_at a link is valid this long; at most MAX_DAYS (the portal's longest choice). */
    public const DEFAULT_DAYS = 7;

    public const MAX_DAYS = 30;

    public const STATUS = ['issued' => 'active', 'sent' => 'active', 'paying' => 'paying', 'completed' => 'completed',
        'expired' => 'expired', 'disabled' => 'deactivated'];

    public function store(Request $request, PaymentLinks $links): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $links) {
            $v = Validator::make($request->json()->all(), [
                'amount_jpy' => ['required', 'integer', new NotBoolean, 'min:1', 'max:'.PaymentService::MAX_AMOUNT_JPY],
                'description' => ['required', 'string', 'max:100'],
                'reusable' => ['sometimes', 'boolean'],
                'expires_at' => ['bail', 'sometimes', 'string', 'date', 'after:now', 'before_or_equal:'.now()->addDays(self::MAX_DAYS)->toIso8601String()],
                'customer_email' => ['sometimes', 'nullable', 'email:rfc', 'max:254'],
                'customer_name' => ['sometimes', 'nullable', 'string', 'max:100'],
                'honorific' => ['sometimes', 'nullable', Rule::in(MerchantInvoice::HONORIFICS)],
                'message' => ['sometimes', 'nullable', 'string', 'max:1000'],
                'locale' => ['sometimes', Rule::in(['ja', 'en'])],
                'metadata' => ['sometimes', 'nullable', 'array', 'max:50'], 'metadata.*' => ['nullable', 'string', 'max:500'],
            ], ['expires_at.before_or_equal' => 'expires_at は作成から'.self::MAX_DAYS.'日以内にしてください。', 'expires_at.after' => 'expires_at は未来の日時にしてください。']);
            if ($v->fails()) {
                return ApiError::validation($v);
            }
            $data = $v->validated();
            if ($error = $this->metadataError($data['metadata'] ?? null)) {
                return $error;
            }
            $merchant = $this->merchant($request);
            $livemode = $this->livemode($request);
            if ($livemode && ! $merchant->usesOnline()) {
                return ApiError::make('online_not_enabled', 'オンライン決済のご利用がない契約です。', 403);
            }
            if ($livemode && $merchant->liveBlocked()) {
                return ApiError::make('initial_fee_unpaid', OnlineFees::API_MESSAGE, 403);
            }
            $payable = Currency::where('enabled', true)->whereIn('code', $merchant->enabled_currencies ?? [])->pluck('code')
                ->filter(fn ($c) => ! $livemode || MerchantWallet::activeFor($merchant->id, $c) !== null);
            if ($payable->isEmpty()) {
                return ApiError::make('wallet_not_registered', '受取ウォレットが登録されていないため、リンクを作成できません。', 400);
            }
            $link = $links->create($merchant, [
                'amount_jpy' => (int) $data['amount_jpy'], 'title' => $data['description'], 'reusable' => (bool) ($data['reusable'] ?? false),
                'customer_email' => $data['customer_email'] ?? null, 'customer_name' => $data['customer_name'] ?? null, 'honorific' => $data['honorific'] ?? null,
                'message' => $data['message'] ?? null, 'metadata' => $data['metadata'] ?? null, 'locale' => $data['locale'] ?? 'ja',
                'expires_at' => isset($data['expires_at']) ? Carbon::parse($data['expires_at'])->setTimezone(config('app.timezone')) : now()->addDays(self::DEFAULT_DAYS),
            ], $request->attributes->get('api_key'), $livemode);
            AuditLog::record('payment_link.created', $request->attributes->get('api_key'), $link, null, $link->only(['number', 'title', 'amount_jpy', 'reusable', 'expires_at']));
            if ($link->customer_email && $livemode) {   // test links never e-mail anyone
                try {
                    $links->send($link);
                } catch (Throwable $e) {
                    // The link exists: answer 201 with sent_at null rather than an error a retry would turn into a second link.
                    report($e);
                }
            }

            return response()->json($this->linkObject($link->fresh()), 201);
        });
    }

    public function index(Request $request): JsonResponse
    {
        $v = Validator::make($request->query(), ['limit' => ['nullable', 'integer', 'min:1', 'max:100'], 'starting_after' => ['nullable', 'string', 'max:32']]);
        if ($v->fails()) {
            return ApiError::validation($v);
        }
        $q = $this->links($request);
        if ($cursor = $request->query('starting_after')) {
            $after = $this->links($request)->where('public_id', $cursor)->value('id');
            if (! $after) {
                return ApiError::make('resource_missing', 'starting_after に指定したリンクが見つかりません。', 404, 'starting_after');
            }
            $q->where('id', '<', $after);
        }
        $limit = (int) $request->query('limit', 20);
        $rows = $q->with('payments:id,payment_link_id,status')->orderByDesc('id')->limit($limit + 1)->get();

        return response()->json(['object' => 'list', 'data' => $rows->take($limit)->map(fn ($l) => $this->linkObject($l))->values(),
            'has_more' => $rows->count() > $limit, 'url' => '/v1/payment_links']);
    }

    /** With the payments made from the link. */
    public function show(Request $request, string $id): JsonResponse
    {
        $link = $this->link($request, $id);
        if (! $link) {
            return $this->missing($id);
        }

        return response()->json($this->linkObject($link) + [
            'payments' => $link->payments()->latest('id')->limit(100)->get()->map(fn ($p) => $this->present($p, false))->values(),
        ]);
    }

    public function deactivate(Request $request, string $id): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $id) {
            $link = $this->link($request, $id);
            if (! $link) {
                return $this->missing($id);
            }
            if ($link->disabled_at === null) {
                $link->update(['disabled_at' => now()]);
                AuditLog::record('payment_link.disabled', $request->attributes->get('api_key'), $link);
            }

            return response()->json($this->linkObject($link));
        });
    }

    private function linkObject(PaymentLink $l): array
    {
        $time = fn (?Carbon $t) => $t?->copy()->setTimezone('Asia/Tokyo')->toIso8601String();

        return [
            'id' => $l->public_id,
            'object' => 'payment_link',
            'number' => $l->number,
            'url' => $l->url(),
            'status' => self::STATUS[$l->status()],
            'amount_jpy' => (int) $l->amount_jpy,
            'description' => $l->title,
            'reusable' => (bool) $l->reusable,
            'completed_count' => $l->completedCount(),
            'customer_email' => $l->customer_email,
            'locale' => $l->locale ?: 'ja',
            'customer_name' => $l->customer_name,
            'honorific' => $l->customer_name ? $l->honorific : null,
            'message' => $l->message,
            'metadata' => $l->metadata ?: (object) [],
            'expires_at' => $time($l->expires_at),
            'sent_at' => $time($l->sent_at),
            'livemode' => (bool) $l->livemode,
            'created' => $time($l->created_at),
        ];
    }

    private function links(Request $request)
    {
        return PaymentLink::anyMode()->where('merchant_id', $this->merchant($request)->id)->where('livemode', $this->livemode($request));
    }

    private function link(Request $request, string $id): ?PaymentLink
    {
        return ExactId::check($this->links($request)->where('public_id', $id)->first(), $id);
    }

    private function missing(string $id): JsonResponse
    {
        return ApiError::make('resource_missing', "決済リンク {$id} は見つかりません。", 404, 'id');
    }
}
