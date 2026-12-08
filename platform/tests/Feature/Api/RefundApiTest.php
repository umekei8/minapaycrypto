<?php

namespace Tests\Feature\Api;

use App\Mail\RefundNoticeMail;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class RefundApiTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $owner;

    private string $test;

    private const ADDR = 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
        $this->test = ApiKey::issue($this->merchant, null, false)[1];
        Mail::fake();
    }

    private function api(?string $key = null): static
    {
        return $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.($key ?? $this->test), 'Accept' => 'application/json']);
    }

    /** A confirmed test payment of ¥5,000 in BTC. */
    private function paid(int $yen = 5000): string
    {
        $id = $this->api()->postJson('/api/v1/payments', ['amount_jpy' => $yen, 'currency' => 'BTC'])->json('id');
        $this->api()->postJson("/api/v1/test/payments/{$id}/confirm")->assertJson(['status' => 'confirmed']);

        return $id;
    }

    public function test_record_list_update_and_cancel_refunds(): void
    {
        $id = $this->paid();
        $unpaid = $this->api()->postJson('/api/v1/payments', ['amount_jpy' => 100])->json('id');
        $this->api()->postJson("/api/v1/payments/{$unpaid}/refunds", ['amount_jpy' => 100, 'method' => 'cash'])
            ->assertStatus(422)->assertJsonPath('error.code', 'payment_not_refundable');

        // Validation
        $this->api()->postJson("/api/v1/payments/{$id}/refunds", ['amount_jpy' => 100])->assertStatus(400)->assertJsonPath('error.param', 'method');
        $this->api()->postJson("/api/v1/payments/{$id}/refunds", ['amount_jpy' => 100, 'method' => 'crypto'])->assertStatus(400);
        $this->api()->postJson("/api/v1/payments/{$id}/refunds", ['amount_jpy' => 100, 'method' => 'crypto',
            'crypto' => ['currency' => 'BTC', 'amount' => '0.0001', 'to_address' => 'nope']])->assertStatus(400)->assertJsonPath('error.param', 'crypto.to_address');
        $this->api()->postJson("/api/v1/payments/{$id}/refunds", ['amount_jpy' => 6000, 'method' => 'cash'])
            ->assertStatus(422)->assertJsonPath('error.code', 'refund_exceeds_payment');

        $res = $this->api()->withHeaders(['Idempotency-Key' => 'rf-1'])->postJson("/api/v1/payments/{$id}/refunds", [
            'amount_jpy' => 2000, 'method' => 'crypto', 'status' => 'pending', 'reason' => 'defective', 'memo' => '注文 10023 一部',
            'crypto' => ['currency' => 'BTC', 'amount' => '0.00013', 'to_address' => self::ADDR], 'metadata' => ['ticket' => 'T-9'],
        ])->assertCreated()->assertJson([
            'id' => 'RF-0001', 'object' => 'refund', 'payment' => $id, 'status' => 'pending', 'amount_jpy' => 2000, 'scope' => 'partial', 'method' => 'crypto',
            'crypto' => ['currency' => 'BTC', 'amount' => '0.00013', 'to_address' => self::ADDR, 'tx_hash' => null],
            'reason' => 'defective', 'metadata' => ['ticket' => 'T-9'], 'created_by' => 'api', 'livemode' => false, 'refunded_at' => null,
        ]);
        $this->api()->withHeaders(['Idempotency-Key' => 'rf-1'])->postJson("/api/v1/payments/{$id}/refunds", [
            'amount_jpy' => 2000, 'method' => 'crypto', 'status' => 'pending', 'reason' => 'defective', 'memo' => '注文 10023 一部',
            'crypto' => ['currency' => 'BTC', 'amount' => '0.00013', 'to_address' => self::ADDR], 'metadata' => ['ticket' => 'T-9'],
        ])->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, Refund::anyMode()->count());
        $this->assertSame('pending', Payment::anyMode()->where('public_id', $id)->value('refund_status'));

        $this->api()->postJson("/api/v1/payments/{$id}/refunds", ['amount_jpy' => 3000, 'method' => 'bank_transfer'])
            ->assertCreated()->assertJson(['id' => 'RF-0002', 'status' => 'succeeded', 'method' => 'bank_transfer', 'crypto' => null, 'reason' => 'requested_by_customer',
                'refunded_at' => '2026-12-10T00:00:00+09:00']);
        $this->api()->postJson("/api/v1/payments/{$id}/refunds", ['amount_jpy' => 1, 'method' => 'cash'])->assertStatus(422);   // ¥5,000 used up

        // Update: the TxHash arrives, the refund is done.
        $this->api()->postJson('/api/v1/refunds/RF-0001', ['method' => 'cash'])->assertStatus(400)->assertJsonPath('error.param', 'method');
        $this->api()->postJson('/api/v1/refunds/RF-0002', ['crypto' => ['tx_hash' => 'ab']])->assertStatus(400)->assertJsonPath('error.param', 'crypto');
        $this->api()->postJson('/api/v1/refunds/RF-0001', ['status' => 'succeeded', 'crypto' => ['tx_hash' => '4be1d07c'], 'refunded_at' => '2026-12-09'])
            ->assertOk()->assertJson(['status' => 'succeeded', 'crypto' => ['amount' => '0.00013', 'to_address' => self::ADDR, 'tx_hash' => '4be1d07c'],
                'refunded_at' => '2026-12-09T00:00:00+09:00']);
        $this->assertSame('full', Payment::anyMode()->where('public_id', $id)->value('refund_status'));
        $log = AuditLog::where('action', 'refund.updated')->latest('id')->first();
        $this->assertSame(['api', ['tx_hash', 'status', 'refunded_at']], [$log->actor_type, array_keys($log->after)]);

        // List and get, per mode.
        $this->api()->getJson('/api/v1/refunds')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', 'RF-0002');
        $this->api()->getJson("/api/v1/payments/{$id}/refunds?status=pending")->assertOk()->assertJsonCount(0, 'data');
        $this->api()->getJson('/api/v1/refunds?method=crypto')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 'RF-0001');
        $this->api()->getJson('/api/v1/refunds?limit=1&starting_after=RF-0002')->assertOk()->assertJsonPath('data.0.id', 'RF-0001')->assertJsonPath('has_more', false);
        $this->api()->getJson('/api/v1/refunds/RF-0001')->assertOk()->assertJsonPath('payment', $id);
        $live = ApiKey::issue($this->merchant, null)[1];
        $this->api($live)->getJson('/api/v1/refunds/RF-0001')->assertNotFound()->assertJsonPath('error.code', 'resource_missing');
        $this->api($live)->getJson('/api/v1/refunds')->assertJsonCount(0, 'data');

        // Cancel frees the amount; a canceled record cannot change.
        $this->api()->postJson('/api/v1/refunds/RF-0002/cancel')->assertStatus(400)->assertJsonPath('error.param', 'cancellation_reason');
        $this->api()->postJson('/api/v1/refunds/RF-0002/cancel', ['cancellation_reason' => '二重登録'])->assertOk()
            ->assertJson(['status' => 'canceled', 'cancellation_reason' => '二重登録']);
        $this->api()->postJson('/api/v1/refunds/RF-0002/cancel', ['cancellation_reason' => 'x'])->assertStatus(422)->assertJsonPath('error.code', 'refund_canceled');
        $this->api()->postJson('/api/v1/refunds/RF-0002', ['memo' => 'x'])->assertStatus(422)->assertJsonPath('error.code', 'refund_canceled');
        $this->assertSame('partial', Payment::anyMode()->where('public_id', $id)->value('refund_status'));
        $this->api()->postJson("/api/v1/payments/{$id}/refunds", ['amount_jpy' => 3000, 'method' => 'cash'])->assertCreated()->assertJsonPath('id', 'RF-0003');

        // Test-mode records stay out of the portal.
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds')->assertOk()->assertDontSee('RF-0001');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds/RF-0001')->assertNotFound();
    }

    public function test_live_records_made_through_the_api_show_in_the_portal_and_send_webhooks(): void
    {
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            public function resolve(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
        Http::fake(['https://shop.example.com/*' => Http::response('ok', 200)]);
        WebhookEndpoint::create(['public_id' => WebhookEndpoint::newPublicId(), 'merchant_id' => $this->merchant->id, 'livemode' => true,
            'url' => 'https://shop.example.com/hooks', 'enabled_events' => ['refund.created'], 'secret' => WebhookEndpoint::newSecret()]);
        $key = ApiKey::issue($this->merchant, null);
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $p->moveTo('overpaid', 'test', ['received_amount' => '0.0004', 'confirmed_at' => now()]);   // 0.0004 BTC ≈ ¥6,000

        $this->api($key[1])->postJson("/api/v1/payments/{$p->public_id}/refunds", ['amount_jpy' => 5500, 'method' => 'crypto',
            'crypto' => ['currency' => 'ETH', 'amount' => '0.011']])->assertCreated()->assertJson(['scope' => 'full', 'crypto' => ['currency' => 'ETH']]);
        $this->assertSame('crypto_other', Refund::first()->method);
        $this->assertSame('refund.created', json_decode(Http::recorded()[0][0]->body(), true)['type']);

        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds')->assertOk()->assertSee('RF-0001');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds/RF-0001')->assertOk()->assertSee('API（キー末尾 '.$key[0]->last4.'）');

        // The portal follows the same limit now.
        $this->flushHeaders()->actingAs($this->owner, 'merchant')->post("/merchant/payments/{$p->public_id}/refunds",
            ['scope' => 'partial', 'amount_jpy' => 1000, 'reason' => 'customer', 'method' => 'cash', 'status' => 'done'])
            ->assertSessionHasErrors('amount_jpy');
        $this->assertSame(1, Refund::count());
    }

    public function test_refund_notice_goes_to_the_customer_once(): void
    {
        $key = ApiKey::issue($this->merchant, null)[1];
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC', 'customer_email' => 'buyer@example.com']);
        $p->moveTo('confirmed', 'test', ['received_amount' => $p->crypto_amount, 'confirmed_at' => now()]);

        $this->api($key)->postJson("/api/v1/payments/{$p->public_id}/refunds", ['amount_jpy' => 1000, 'method' => 'crypto', 'status' => 'pending', 'notify_customer' => true,
            'crypto' => ['currency' => 'BTC', 'amount' => '0.0001', 'to_address' => self::ADDR]])->assertCreated()->assertJson(['notify_customer' => true, 'customer_notified_at' => null]);
        Mail::assertNothingSent();   // not done yet
        $this->api($key)->postJson('/api/v1/refunds/RF-0001', ['status' => 'succeeded'])->assertOk()->assertJsonPath('customer_notified_at', '2026-12-10T12:00:00+09:00');
        Mail::assertSent(RefundNoticeMail::class, fn ($m) => $m->hasTo('buyer@example.com') && ! str_contains($m->render(), self::ADDR));
        $this->api($key)->postJson('/api/v1/refunds/RF-0001', ['memo' => 'x'])->assertOk();
        Mail::assertSent(RefundNoticeMail::class, 1);

        // Without the flag, or in test mode: no mail.
        $this->api($key)->postJson("/api/v1/payments/{$p->public_id}/refunds", ['amount_jpy' => 1000, 'method' => 'cash'])->assertCreated();
        $id = $this->paid();
        $this->api()->postJson("/api/v1/payments/{$id}/refunds", ['amount_jpy' => 1000, 'method' => 'cash', 'notify_customer' => true])->assertCreated();
        Mail::assertSent(RefundNoticeMail::class, 1);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds/RF-0001')->assertSee('お客様への通知');
    }
}
