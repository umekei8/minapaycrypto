<?php

namespace Tests\Feature\Api;

use App\Models\ApiKey;
use App\Models\Payment;
use App\Models\WebhookDelivery;
use App\Services\Webhooks\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class ApiToolsTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private string $test;

    private string $live;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->test = ApiKey::issue($this->merchant, null, false)[1];
        $this->live = ApiKey::issue($this->merchant, null)[1];
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            public function resolve(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
    }

    private function api(string $key): static
    {
        return $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json']);
    }

    public function test_quote_and_rate_limit_headers(): void
    {
        $this->api($this->live)->getJson('/api/v1/quote')->assertStatus(400)->assertJsonPath('error.param', 'amount_jpy');
        $res = $this->api($this->live)->getJson('/api/v1/quote?amount_jpy=10000&platform_fee_payer=customer')->assertOk()
            ->assertJson(['object' => 'quote', 'amount_jpy' => 10000, 'platform_fee' => ['payer' => 'customer'], 'livemode' => true])
            ->assertHeader('X-RateLimit-Limit', '100')->assertHeader('X-RateLimit-Remaining', '98');
        $this->assertSame(10000 + $res->json('platform_fee.amount_jpy'), $res->json('total_jpy'));
        $this->assertSame('BTC', $res->json('currencies.BTC.network') ? 'BTC' : null);
        $this->assertMatchesRegularExpression('/^0\.000\d+$/', $res->json('currencies.BTC.crypto_amount'));
        $this->assertSame('1.00', $res->json('currencies.JPYC.rate_jpy'));   // JPYC is pegged to the yen
        $this->assertSame(0, Payment::anyMode()->count());   // a quote creates nothing
    }

    public function test_update_currency_metadata_and_qr(): void
    {
        $id = $this->api($this->test)->postJson('/api/v1/payments', ['amount_jpy' => 3000, 'metadata' => ['order' => '1', 'tmp' => 'x']])->assertCreated()->json('id');
        $this->api($this->test)->getJson("/api/v1/payments/{$id}/qr")->assertStatus(422)->assertJsonPath('error.type', 'payment_state_error')->assertJsonPath('error.code', 'payment_unexpected_state');
        $this->api($this->test)->postJson("/api/v1/payments/{$id}", [])->assertStatus(400)->assertJsonPath('error.code', 'parameter_missing');
        $this->api($this->test)->postJson("/api/v1/payments/{$id}", ['currency' => 'DOGE'])->assertStatus(400);

        $this->api($this->test)->withHeaders(['Idempotency-Key' => 'u-1'])->postJson("/api/v1/payments/{$id}", [
            'currency' => 'xrp', 'description' => '注文 #1', 'metadata' => ['tmp' => null, 'ship' => 'yes'],
        ])->assertOk()->assertJson(['currency' => 'XRP', 'description' => '注文 #1', 'metadata' => ['order' => '1', 'ship' => 'yes']])
            ->assertJsonMissingPath('metadata.tmp');
        $this->api($this->test)->withHeaders(['Idempotency-Key' => 'u-1'])->postJson("/api/v1/payments/{$id}", [
            'currency' => 'xrp', 'description' => '注文 #1', 'metadata' => ['tmp' => null, 'ship' => 'yes'],
        ])->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->api($this->test)->postJson("/api/v1/payments/{$id}", ['currency' => 'BTC'])->assertStatus(422);
        $this->api($this->test)->postJson("/api/v1/payments/{$id}", ['metadata' => ['note' => 'a']])->assertOk()->assertJsonPath('metadata.note', 'a');

        $this->api($this->test)->getJson("/api/v1/payments/{$id}/qr")->assertStatus(422)->assertJsonPath('error.type', 'payment_state_error')->assertJsonPath('error.code', 'payment_unexpected_state');   // test payments have no payment URI
        $id = $this->api($this->live)->postJson('/api/v1/payments', ['amount_jpy' => 3000, 'currency' => 'BTC'])->assertCreated()->json('id');
        $qr = $this->api($this->live)->get("/api/v1/payments/{$id}/qr?size=200")->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringContainsString('<svg', $qr->getContent());
        $this->api($this->live)->getJson("/api/v1/payments/{$id}/qr?size=10")->assertStatus(400);
        $this->api($this->test)->getJson("/api/v1/payments/{$id}/qr")->assertNotFound();
    }

    public function test_summary_days_are_whole_japan_days(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 23:30', 'Asia/Tokyo'));
        $this->rate('BTC', '15000000');
        $id = $this->api($this->test)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'BTC'])->assertCreated()->json('id');
        $this->api($this->test)->postJson("/api/v1/test/payments/{$id}/confirm")->assertOk();

        $this->api($this->test)->getJson('/api/v1/reports/summary?from=2026-12-10&to=2026-12-10')->assertJsonPath('totals.count', 1);
        $this->api($this->test)->getJson('/api/v1/reports/summary?from=2026-12-11&to=2026-12-11')->assertJsonPath('totals.count', 0);
    }

    public function test_summary_counts_completed_payments_per_day_and_currency(): void
    {
        foreach ([['BTC', 1000], ['BTC', 2000], ['ETH', 4000]] as $i => [$c, $amount]) {
            $id = $this->api($this->test)->postJson('/api/v1/payments', ['amount_jpy' => $amount, 'currency' => $c])->assertCreated()->json('id');
            $this->api($this->test)->postJson("/api/v1/test/payments/{$id}/confirm")->assertOk();
            $this->travel(1)->days();
            $this->rate('BTC', '15000000');
            $this->rate('ETH', '500000');
        }
        $this->api($this->test)->postJson('/api/v1/payments', ['amount_jpy' => 9999, 'currency' => 'BTC']);   // still open: not counted

        $url = '/api/v1/reports/summary?from=2026-12-10&to=2026-12-31';
        $this->api($this->test)->getJson($url)->assertOk()->assertJson(['object' => 'report.summary', 'timezone' => 'Asia/Tokyo',
            'totals' => ['count' => 3, 'amount_jpy' => 7000], 'refunds' => ['count' => 0], 'livemode' => false]);
        $this->api($this->test)->getJson($url.'&group_by=day')->assertJsonCount(3, 'groups')->assertJsonPath('groups.0.date', '2026-12-10')
            ->assertJsonPath('groups.2.amount_jpy', 4000);
        $this->api($this->test)->getJson($url.'&group_by=currency')->assertJsonCount(2, 'groups')
            ->assertJsonPath('groups.0.currency', 'BTC')->assertJsonPath('groups.0.count', 2);
        $this->api($this->live)->getJson($url)->assertJsonPath('totals.count', 0);
        $this->api($this->test)->getJson('/api/v1/reports/summary?from=2025-01-01&to=2026-12-31')->assertStatus(400)->assertJsonPath('error.param', 'to');
        $this->api($this->test)->getJson('/api/v1/reports/summary?from=2026-12-10&to=2026-12-01')->assertStatus(400);
    }

    public function test_delivery_log_and_redelivery(): void
    {
        $up = false;
        Http::fake(function () use (&$up) {
            return $up ? Http::response('ok', 200) : Http::response('down', 503);
        });
        $we = $this->api($this->test)->postJson('/api/v1/webhook_endpoints', ['url' => 'https://shop.example.com/h', 'enabled_events' => ['*']])->assertCreated()->json('id');
        $this->api($this->test)->postJson('/api/v1/payments', ['amount_jpy' => 100])->assertCreated();

        $this->api($this->test)->getJson("/api/v1/webhook_endpoints/{$we}/deliveries")->assertOk()->assertJsonCount(1, 'data')
            ->assertJson(['data' => [['object' => 'webhook_delivery', 'type' => 'payment.created', 'status' => 'pending', 'attempts' => 1, 'response_status' => 503]]]);
        $this->api($this->live)->getJson("/api/v1/webhook_endpoints/{$we}/deliveries")->assertNotFound();
        $this->api($this->test)->getJson("/api/v1/webhook_endpoints/{$we}/deliveries?status=succeeded")->assertJsonCount(0, 'data');

        $up = true;
        $event = WebhookDelivery::first()->event->public_id;
        $this->api($this->test)->postJson("/api/v1/events/{$event}/redeliver", ['endpoint' => 'we_nope'])->assertNotFound();
        // An endpoint added after the event never received it: nothing to resend.
        $later = $this->api($this->test)->postJson('/api/v1/webhook_endpoints', ['url' => 'https://shop.example.com/h2', 'enabled_events' => ['*']])->assertCreated()->json('id');
        $this->api($this->test)->postJson("/api/v1/events/{$event}/redeliver", ['endpoint' => $later])->assertStatus(422)
            ->assertJsonPath('error.type', 'payment_state_error')->assertJsonPath('error.code', 'invalid_state');
        $this->api($this->test)->postJson("/api/v1/events/{$event}/redeliver")->assertOk()
            ->assertJson(['data' => [['status' => 'succeeded', 'attempts' => 2, 'response_status' => 200]]]);
        $this->api($this->live)->postJson("/api/v1/events/{$event}/redeliver")->assertNotFound();
    }
}
