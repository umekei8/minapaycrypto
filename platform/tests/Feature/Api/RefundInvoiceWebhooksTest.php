<?php

namespace Tests\Feature\Api;

use App\Models\MerchantInvoice;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\WebhookEndpoint;
use App\Services\Payments\MerchantInvoices;
use App\Services\Webhooks\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class RefundInvoiceWebhooksTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            public function resolve(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
        Mail::fake();
        Http::fake(['https://shop.example.com/*' => Http::response('ok', 200)]);
    }

    private function endpoint(?array $events = null): WebhookEndpoint
    {
        return WebhookEndpoint::create(['public_id' => WebhookEndpoint::newPublicId(), 'merchant_id' => $this->merchant->id, 'livemode' => true,
            'url' => 'https://shop.example.com/hooks', 'enabled_events' => $events, 'secret' => WebhookEndpoint::newSecret()]);
    }

    /** Bodies posted to the endpoint, in order. */
    private function sent(): array
    {
        return Http::recorded()->map(fn ($pair) => json_decode($pair[0]->body(), true))->values()->all();
    }

    public function test_refund_records_send_created_updated_and_canceled(): void
    {
        $this->endpoint(['refund.created', 'refund.updated', 'refund.canceled']);
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $p->moveTo('confirmed', 'test', ['received_amount' => $p->crypto_amount, 'confirmed_at' => now()]);

        $this->actingAs($this->owner, 'merchant')->post("/merchant/payments/{$p->public_id}/refunds", ['scope' => 'partial', 'amount_jpy' => 2000,
            'reason' => 'customer', 'method' => 'crypto_same', 'currency' => 'BTC', 'crypto_amount' => '0.0001',
            'to_address' => 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq', 'tx_hash' => 'ab12', 'status' => 'pending'])->assertRedirect('/merchant/refunds/RF-0001');
        $this->actingAs($this->owner, 'merchant')->put('/merchant/refunds/RF-0001', ['scope' => 'partial', 'amount_jpy' => 2000, 'reason' => 'customer',
            'method' => 'crypto_same', 'currency' => 'BTC', 'crypto_amount' => '0.0001', 'to_address' => 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq',
            'tx_hash' => 'ab12', 'status' => 'pending'])->assertRedirect();   // nothing changed: no event
        $this->actingAs($this->owner, 'merchant')->put('/merchant/refunds/RF-0001', ['scope' => 'partial', 'amount_jpy' => 2000, 'reason' => 'customer',
            'method' => 'crypto_same', 'currency' => 'BTC', 'crypto_amount' => '0.0001', 'to_address' => 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq',
            'tx_hash' => 'ab12', 'status' => 'done', 'refunded_at' => now()->toDateString()])->assertRedirect();
        $this->actingAs($this->owner, 'merchant')->post('/merchant/refunds/RF-0001/cancel', ['reason' => '入力ミス'])->assertRedirect();

        $sent = $this->sent();
        $this->assertSame(['refund.created', 'refund.updated', 'refund.canceled'], array_column($sent, 'type'));
        $this->assertSame([
            'id' => 'RF-0001', 'object' => 'refund', 'payment' => $p->public_id, 'status' => 'pending', 'amount_jpy' => 2000, 'scope' => 'partial', 'method' => 'crypto',
            'crypto' => ['currency' => 'BTC', 'amount' => '0.0001', 'to_address' => 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq', 'tx_hash' => 'ab12'],
            'reason' => 'requested_by_customer',
        ], array_intersect_key($sent[0]['data']['object'], array_flip(['id', 'object', 'payment', 'status', 'amount_jpy', 'scope', 'method', 'crypto', 'reason'])));
        $this->assertSame('succeeded', $sent[1]['data']['object']['status']);
        $this->assertSame(['canceled', '入力ミス'], [$sent[2]['data']['object']['status'], $sent[2]['data']['object']['cancellation_reason']]);
        $this->assertTrue($sent[0]['livemode']);
    }

    public function test_invoices_send_sent_paid_and_voided(): void
    {
        $this->endpoint(['invoice.sent', 'invoice.paid', 'invoice.voided']);
        $form = [
            'customer_name' => '株式会社サンプル', 'honorific' => '御中', 'customer_email' => 'billing@example.com', 'title' => '12月分 保守',
            'due_on' => '2026-12-31', 'price_mode' => 'excl', 'action' => 'issue',
            'lines' => [['description' => '保守', 'quantity' => '2', 'unit_price' => '10000', 'tax_rate' => '10']],
        ];
        $this->actingAs($this->owner, 'merchant')->post('/merchant/invoices', $form)->assertRedirect();
        $i = MerchantInvoice::latest('id')->first();
        $this->assertStringStartsWith('inv_', $i->public_id);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/invoices/'.$i->id.'/resend')->assertSessionHas('status');

        // The customer pays: the payment's confirmation also pays the invoice, once.
        $p = app(MerchantInvoices::class)->start($i, 'BTC');
        $p->moveTo('confirmed', 'test', ['received_amount' => $p->crypto_amount, 'confirmed_at' => now()]);
        $p->moveTo('overpaid', 'test');

        $this->actingAs($this->owner, 'merchant')->post('/merchant/invoices', $form)->assertRedirect();
        $second = MerchantInvoice::latest('id')->first();
        $this->actingAs($this->owner, 'merchant')->post('/merchant/invoices/'.$second->id.'/void')->assertSessionHas('status');

        $sent = $this->sent();
        $this->assertSame(['invoice.sent', 'invoice.sent', 'invoice.paid', 'invoice.sent', 'invoice.voided'], array_column($sent, 'type'));
        $this->assertSame(['id' => $i->public_id, 'object' => 'invoice', 'number' => 'MP-INV-0001', 'status' => 'open', 'total_jpy' => 22000, 'due_date' => '2026-12-31',
            'hosted_invoice_url' => $i->url(), 'payment' => null],
            array_intersect_key($sent[0]['data']['object'], array_flip(['id', 'object', 'number', 'status', 'total_jpy', 'due_date', 'hosted_invoice_url', 'payment'])));
        $this->assertSame([['description' => '保守', 'quantity' => 2, 'unit_amount_jpy' => 10000, 'tax_rate' => '10']], $sent[0]['data']['object']['lines']);
        $this->assertSame(['paid', $p->public_id], [$sent[2]['data']['object']['status'], $sent[2]['data']['object']['payment']]);
        $this->assertSame(['void', null, 'MP-INV-0002'], [$sent[4]['data']['object']['status'], $sent[4]['data']['object']['hosted_invoice_url'], $sent[4]['data']['object']['number']]);
        $this->assertSame(1, Payment::count());
    }

    public function test_endpoints_choose_the_new_events_in_the_portal(): void
    {
        $this->actingAs($this->owner, 'merchant')->get('/merchant/api')->assertOk();
        $this->actingAs($this->owner, 'merchant')->post('/merchant/api/webhooks', ['url' => 'https://shop.example.com/h', 'mode' => 'live',
            'scope' => 'selected', 'events' => ['refund.created', 'invoice.paid']])->assertOk()->assertSee('whsec_', false);
        $this->assertSame(['refund.created', 'invoice.paid'], WebhookEndpoint::first()->enabled_events);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/api/webhooks/'.WebhookEndpoint::first()->public_id)->assertOk()
            ->assertSee('invoice.voided')->assertSee('refund.canceled');
    }
}
