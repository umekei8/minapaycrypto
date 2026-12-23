<?php

namespace App\Http\Controllers\Api;

use App\Http\Api\ApiError;
use App\Models\AuditLog;
use App\Models\WebhookEndpoint;
use App\Services\Merchants\OnlineFees;
use App\Services\Webhooks\HostResolver;
use App\Support\ExactId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Webhook endpoints through the API, in the key's mode (a test key manages test endpoints).
 * Same rules as the portal: https only, public addresses only, 5 per mode, the signing
 * secret shown once (on create and rotate), the old one signing for 24 more hours.
 */
class V1WebhookEndpointsController extends V1Controller
{
    public function store(Request $request, HostResolver $resolver): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $resolver) {
            $data = $this->validated($request, $resolver, true);
            if ($data instanceof JsonResponse) {
                return $data;
            }
            $merchant = $this->merchant($request);
            $livemode = $this->livemode($request);
            if ($livemode && ! $merchant->usesOnline()) {
                return ApiError::make('online_not_enabled', 'オンライン決済のご利用がない契約です。', 403);
            }
            if ($livemode && $merchant->liveBlocked()) {
                return ApiError::make('initial_fee_unpaid', OnlineFees::API_MESSAGE, 403);
            }
            if (WebhookEndpoint::where('merchant_id', $merchant->id)->where('livemode', $livemode)->count() >= WebhookEndpoint::MAX_PER_MODE) {
                return ApiError::make('webhook_endpoint_limit', 'Webhook の送信先は本番・テストそれぞれ'.WebhookEndpoint::MAX_PER_MODE.'件までです。', 400);
            }
            $secret = WebhookEndpoint::newSecret();
            $endpoint = WebhookEndpoint::create(['public_id' => WebhookEndpoint::newPublicId(), 'merchant_id' => $merchant->id, 'livemode' => $livemode,
                'url' => $data['url'], 'description' => $data['description'] ?? null, 'enabled_events' => $data['events'], 'secret' => $secret]);
            AuditLog::record('webhook_endpoint.created', $request->attributes->get('api_key'), $endpoint, null, ['livemode' => $livemode]);

            return response()->json(self::endpointObject($endpoint) + ['secret' => $secret], 201);
        });
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['object' => 'list', 'data' => $this->endpoints($request)->orderByDesc('id')->get()->map(fn ($e) => self::endpointObject($e))->values(),
            'has_more' => false, 'url' => '/v1/webhook_endpoints']);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $e = $this->endpoint($request, $id);

        return $e ? response()->json(self::endpointObject($e)) : $this->missing($id);
    }

    /** url, description, enabled_events, and disabled (true stops sending, false resumes). */
    public function update(Request $request, string $id, HostResolver $resolver): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $id, $resolver) {
            $e = $this->endpoint($request, $id);
            if (! $e) {
                return $this->missing($id);
            }
            $data = $this->validated($request, $resolver, false);
            if ($data instanceof JsonResponse) {
                return $data;
            }
            $columns = [];
            foreach (['url' => 'url', 'description' => 'description', 'events' => 'enabled_events'] as $in => $column) {
                if (array_key_exists($in, $data)) {
                    $columns[$column] = $data[$in];
                }
            }
            $key = $request->attributes->get('api_key');
            if (array_key_exists('disabled', $data)) {
                $disable = (bool) $data['disabled'];
                if ($disable && $e->disabled_at === null) {
                    $columns += ['disabled_at' => now(), 'disabled_reason' => 'manual'];
                    AuditLog::record('webhook_endpoint.disabled', $key, $e);
                } elseif (! $disable && $e->disabled_at !== null) {
                    $columns += ['disabled_at' => null, 'disabled_reason' => null, 'failing_since' => null];
                    AuditLog::record('webhook_endpoint.enabled', $key, $e);
                }
            }
            $e->update($columns);
            $changed = array_values(array_intersect(array_keys($e->getChanges()), ['url', 'description', 'enabled_events']));
            if ($changed) {
                AuditLog::record('webhook_endpoint.updated', $key, $e, null, ['fields' => $changed]);
            }

            return response()->json(self::endpointObject($e->fresh()));
        });
    }

    public function rotate(Request $request, string $id): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $id) {
            $e = $this->endpoint($request, $id);
            if (! $e) {
                return $this->missing($id);
            }
            $secret = WebhookEndpoint::newSecret();
            $e->update(['old_secret' => $e->secret, 'old_secret_expires_at' => now()->addHours(WebhookEndpoint::ROTATION_HOURS), 'secret' => $secret]);
            AuditLog::record('webhook_endpoint.secret_rotated', $request->attributes->get('api_key'), $e);

            return response()->json(self::endpointObject($e) + ['secret' => $secret]);
        });
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $e = $this->endpoint($request, $id);
        if (! $e) {
            return $this->missing($id);
        }
        $e->delete();
        AuditLog::record('webhook_endpoint.deleted', $request->attributes->get('api_key'), $e);

        return response()->json(['id' => $e->public_id, 'object' => 'webhook_endpoint', 'deleted' => true]);
    }

    public static function endpointObject(WebhookEndpoint $e): array
    {
        $time = fn (?Carbon $t) => $t?->copy()->setTimezone('Asia/Tokyo')->toIso8601String();

        return [
            'id' => $e->public_id,
            'object' => 'webhook_endpoint',
            'url' => $e->url,
            'description' => $e->description,
            'enabled_events' => $e->enabled_events ?? ['*'],
            'status' => $e->disabled_at ? 'disabled' : 'enabled',
            'disabled_reason' => $e->disabled_reason,           // manual / failing (5 days of failures)
            'failing_since' => $time($e->failing_since),
            'previous_secret_expires_at' => $e->old_secret_expires_at?->isFuture() ? $time($e->old_secret_expires_at) : null,
            'livemode' => (bool) $e->livemode,
            'created' => $time($e->created_at),
            'updated' => $time($e->updated_at),
        ];
    }

    /** @return array<string, mixed>|JsonResponse  validated input ('events': null = every event) */
    private function validated(Request $request, HostResolver $resolver, bool $creating): array|JsonResponse
    {
        $v = Validator::make($request->json()->all(), [
            'url' => [$creating ? 'required' : 'sometimes', 'string', 'max:2000', 'url:https'],
            'description' => ['sometimes', 'nullable', 'string', 'max:100'],
            'enabled_events' => [$creating ? 'required' : 'sometimes', 'array', 'min:1'],
            'enabled_events.*' => ['string', Rule::in(array_merge(['*'], array_keys(WebhookEndpoint::EVENTS)))],
            'disabled' => ['sometimes', 'boolean'],
        ], ['url.url' => 'url は https:// で始まる URL にしてください。', 'enabled_events.*.in' => 'enabled_events に使えないイベントがあります。']);
        if ($v->fails()) {
            return ApiError::validation($v);
        }
        $data = $v->validated();
        if (isset($data['url']) && ($error = $resolver->urlError($data['url']))) {
            return ApiError::make('parameter_invalid', $error, 400, 'url');
        }
        if (array_key_exists('enabled_events', $data)) {
            $events = array_values(array_unique($data['enabled_events']));
            if (in_array('*', $events, true) && count($events) > 1) {
                return ApiError::make('parameter_invalid', '"*"（すべて）は単独で指定してください。', 400, 'enabled_events');
            }
            $data['events'] = $events === ['*'] ? null : $events;
            unset($data['enabled_events']);
        }

        return $data;
    }

    private function endpoints(Request $request)
    {
        return WebhookEndpoint::where('merchant_id', $this->merchant($request)->id)->where('livemode', $this->livemode($request));
    }

    private function endpoint(Request $request, string $id): ?WebhookEndpoint
    {
        return ExactId::check($this->endpoints($request)->where('public_id', $id)->first(), $id);
    }

    private function missing(string $id): JsonResponse
    {
        return ApiError::make('resource_missing', "Webhook の送信先 {$id} は見つかりません。", 404, 'id');
    }
}
