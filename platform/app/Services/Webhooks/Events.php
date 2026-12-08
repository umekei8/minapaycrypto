<?php

namespace App\Services\Webhooks;

use App\Http\Presenters\PaymentPresenter;
use App\Models\Payment;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records events (evt_…) and queues one delivery per interested endpoint. Called inside the
 * transaction that changes the payment, so an event exists exactly when the change does;
 * sending starts only after the commit (Deliverer::soon).
 */
class Events
{
    public const API_VERSION = '2026-12-01';

    public function __construct(private Deliverer $deliverer) {}

    public function payment(Payment $p, string $type): WebhookEvent
    {
        return $this->record($p->merchant_id, (bool) $p->livemode, $type, PaymentPresenter::merchant($p), $p->id);
    }

    /** @param  WebhookEndpoint|null  $only  send to this endpoint only (test sends) */
    public function record(int $merchantId, bool $livemode, string $type, array $object, ?int $paymentId = null, ?WebhookEndpoint $only = null): WebhookEvent
    {
        $id = 'evt_'.Str::random(24);
        $now = now();
        $payload = json_encode([
            'id' => $id, 'object' => 'event', 'type' => $type, 'api_version' => self::API_VERSION,
            'created' => $now->copy()->setTimezone('Asia/Tokyo')->toIso8601String(), 'livemode' => $livemode,
            'data' => ['object' => $object],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $event = WebhookEvent::create(['public_id' => $id, 'merchant_id' => $merchantId, 'livemode' => $livemode, 'type' => $type,
            'payment_id' => $paymentId, 'payload' => $payload, 'created_at' => $now]);

        $endpoints = $only ? collect([$only]) : WebhookEndpoint::where('merchant_id', $merchantId)->where('livemode', $livemode)
            ->whereNull('disabled_at')->get()->filter(fn (WebhookEndpoint $e) => $e->wants($type));
        $ids = [];
        foreach ($endpoints as $e) {
            $ids[] = WebhookDelivery::create(['event_id' => $event->id, 'webhook_endpoint_id' => $e->id, 'status' => 'pending', 'next_attempt_at' => $now])->id;
        }
        if ($ids) {
            DB::afterCommit(fn () => $this->deliverer->soon($ids));
        }

        return $event;
    }
}
