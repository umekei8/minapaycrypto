<?php

namespace Tests\Feature\Api;

use App\Models\ApiKey;
use App\Models\WebhookEvent;
use App\Services\Payments\Alerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class ConfirmationDelayTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        Mail::fake();
    }

    private function delayed(): array
    {
        return WebhookEvent::where('type', 'payment.confirmation_delayed')->pluck('payment_id')->all();
    }

    public function test_live_payments_detected_too_long_send_it_once(): void
    {
        $btc = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $eth = $this->pay(['amount_jpy' => 5000, 'currency' => 'ETH']);
        foreach ([$btc, $eth] as $p) {
            $p->moveTo('detected', 'test', ['detected_at' => now(), 'received_amount' => $p->crypto_amount]);
        }
        $this->travel(31)->minutes();
        app(Alerts::class)->scanDelays();
        $this->assertSame([$eth->id], $this->delayed());   // ETH after 30 minutes, BTC not yet
        $this->travel(90)->minutes();
        app(Alerts::class)->scanDelays();
        app(Alerts::class)->scanDelays();
        $this->assertEqualsCanonicalizing([$eth->id, $btc->id], $this->delayed());
    }

    public function test_test_mode_delay_action(): void
    {
        $key = ApiKey::issue($this->merchant, null, false)[1];
        $h = ['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json'];
        $id = $this->withHeaders($h)->postJson('/api/v1/payments', ['amount_jpy' => 5000, 'currency' => 'BTC'])->json('id');
        $this->withHeaders($h)->postJson("/api/v1/test/payments/{$id}/delay")->assertStatus(422);
        $this->withHeaders($h)->postJson("/api/v1/test/payments/{$id}/detect")->assertOk()->assertJsonPath('status', 'detected');
        $this->withHeaders($h)->postJson("/api/v1/test/payments/{$id}/delay")->assertOk()->assertJsonPath('status', 'detected');
        $this->withHeaders($h)->getJson('/api/v1/events?type=payment.confirmation_delayed')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.data.object.id', $id);
        $this->get("/pay/{$id}")->assertSee('承認の遅延を通知');
    }

    public function test_test_mode_fail_action(): void
    {
        $key = ApiKey::issue($this->merchant, null, false)[1];
        $h = ['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json'];
        $id = $this->withHeaders($h)->postJson('/api/v1/payments', ['amount_jpy' => 5000, 'currency' => 'BTC'])->json('id');
        $this->withHeaders($h)->postJson("/api/v1/test/payments/{$id}/fail")->assertStatus(422)->assertJsonPath('error.code', 'invalid_state');
        $this->withHeaders($h)->postJson("/api/v1/test/payments/{$id}/detect")->assertOk()->assertJsonPath('status', 'detected');
        $this->withHeaders($h)->postJson("/api/v1/test/payments/{$id}/fail")->assertOk()->assertJsonPath('status', 'failed')
            ->assertJsonPath('transactions.0.status', 'dropped');
        $this->withHeaders($h)->getJson('/api/v1/events?type=payment.failed')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.data.object.id', $id);
        $this->withHeaders($h)->postJson("/api/v1/test/payments/{$id}/fail")->assertStatus(422);
    }
}
