<?php

namespace Tests\Feature\Api;

use App\Mail\WebhookDisabledMail;
use App\Models\ApiKey;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\PaymentAlert;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Models\WebhookEvent;
use App\Services\Webhooks\Deliverer;
use App\Services\Webhooks\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class TestModeAndWebhooksTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $owner;

    private object $dns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
        $this->dns = new class extends HostResolver
        {
            public array $map = [];

            public function resolve(string $host): array
            {
                return $this->map[$host] ?? (filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ['93.184.216.34']);
            }
        };
        $this->app->instance(HostResolver::class, $this->dns);
        Mail::fake();
    }

    private function api(string $key): static
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json']);
    }

    private function sandboxKey(): string
    {
        return ApiKey::issue($this->merchant, null, false)[1];
    }

    /** Registers an endpoint through the portal and returns [endpoint, secret]. */
    private function endpoint(array $form): array
    {
        $res = $this->actingAs($this->owner, 'merchant')->post('/merchant/api/webhooks', $form + ['mode' => 'test', 'scope' => 'all'])->assertOk();
        preg_match('/whsec_[A-Za-z0-9]{32}/', $res->getContent(), $m);

        return [WebhookEndpoint::latest('id')->first(), $m[0]];
    }

    private function verify(ClientRequest $r, string $secret): bool
    {
        parse_str(str_replace(',', '&', $r->header('MinaPay-Signature')[0]), $sig);

        return hash_equals(hash_hmac('sha256', $sig['t'].'.'.$r->body(), $secret), (string) $sig['v1']);
    }

    public function test_test_keys_make_payments_kept_apart_from_real_data(): void
    {
        MerchantWallet::query()->delete();   // test mode needs no wallet
        $test = $this->sandboxKey();
        $live = ApiKey::issue($this->merchant, null)[1];
        $id = $this->api($test)->postJson('/api/v1/payments', ['amount_jpy' => 5500, 'currency' => 'BTC'])->assertCreated()
            ->assertJson(['livemode' => false, 'status' => 'awaiting_payment', 'payment_uri' => null])->json('id');
        $this->assertSame('TEST-MODE-DO-NOT-SEND', Payment::anyMode()->where('public_id', $id)->value('pay_to_address'));

        // Invisible to the live key, the portals and the totals.
        $this->api($live)->getJson('/api/v1/payments/'.$id)->assertNotFound();
        $this->api($live)->getJson('/api/v1/payments')->assertJsonCount(0, 'data');
        $this->assertSame(0, Payment::count());
        $this->actingAs($this->owner, 'merchant')->get('/merchant/payments')->assertOk()->assertDontSee($id);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/payments/'.$id)->assertNotFound();
        $this->actingAs($this->owner, 'merchant')->get('/merchant/api')->assertOk()->assertSee($id);
        $this->api($test)->getJson('/api/v1/account')->assertJson(['livemode' => false, 'currencies' => ['BTC', 'ETH', 'SOL', 'XRP', 'JPYC']]);
        $this->api($live)->getJson('/api/v1/account')->assertJson(['livemode' => true, 'currencies' => []]);

        // Simulated transfers: less, then the rest, then confirmations.
        $this->api($live)->postJson('/api/v1/test/payments/'.$id.'/detect')->assertStatus(400)->assertJsonPath('error.code', 'livemode_not_allowed');
        $this->api($test)->postJson('/api/v1/test/payments/'.$id.'/detect', ['amount' => 'abc'])->assertStatus(400)->assertJsonPath('error.code', 'parameter_invalid');
        $this->api($test)->postJson('/api/v1/test/payments/'.$id.'/detect', ['amount' => '0.0001'])->assertOk()->assertJson(['status' => 'underpaid', 'received_amount' => '0.0001']);
        $this->api($test)->postJson('/api/v1/test/payments/'.$id.'/confirm')->assertStatus(422)->assertJsonPath('error.code', 'invalid_state');
        $this->api($test)->postJson('/api/v1/test/payments/'.$id.'/detect')->assertOk()->assertJson(['status' => 'detected']);
        $this->api($test)->postJson('/api/v1/test/payments/'.$id.'/confirm')->assertOk()->assertJson(['status' => 'confirmed']);
        $this->assertSame(0, PaymentAlert::count());   // underpaid in test mode raises no alert
        Mail::assertNothingSent();

        // Overpaid in one go, and expiry.
        $id2 = $this->api($test)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->json('id');
        $asked = Payment::anyMode()->where('public_id', $id2)->first()->crypto_amount;
        $this->api($test)->postJson('/api/v1/test/payments/'.$id2.'/detect', ['amount' => '1'])->assertOk()->assertJson(['status' => 'detected']);
        $this->api($test)->postJson('/api/v1/test/payments/'.$id2.'/confirm')->assertOk()->assertJson(['status' => 'overpaid']);
        $this->assertTrue((float) $asked < 1);
        $id3 = $this->api($test)->postJson('/api/v1/payments', ['amount_jpy' => 1000])->json('id');
        $this->api($test)->postJson('/api/v1/test/payments/'.$id3.'/expire')->assertOk()->assertJson(['status' => 'expired']);
    }

    public function test_test_checkout_page_has_buttons_instead_of_an_address(): void
    {
        $test = $this->sandboxKey();
        $id = $this->api($test)->postJson('/api/v1/payments', ['amount_jpy' => 5500, 'customer_email' => 'buyer@example.com'])->json('id');
        $this->get('/pay/'.$id)->assertOk()->assertSee('テストモード')->assertSee('支払う暗号資産を選択');
        $this->post('/pay/'.$id.'/currency', ['currency' => 'BTC'])->assertRedirect('/pay/'.$id);
        $this->get('/pay/'.$id)->assertOk()->assertSee('テスト操作')->assertDontSee('bc1qtest')->assertDontSee('<svg', false);
        $this->post('/pay/'.$id.'/test/underpay')->assertRedirect('/pay/'.$id);
        $this->assertSame('underpaid', Payment::anyMode()->where('public_id', $id)->value('status'));
        $this->post('/pay/'.$id.'/test/detect')->assertRedirect();
        $this->post('/pay/'.$id.'/test/confirm')->assertRedirect();
        $this->get('/pay/'.$id)->assertOk()->assertSee('お支払いが完了しました');
        $this->assertSame('confirmed', Payment::anyMode()->where('public_id', $id)->value('status'));
        Mail::assertNothingSent();   // no receipt for test payments

        // Real payments have no test buttons.
        $live = $this->api(ApiKey::issue($this->merchant, null)[1])->postJson('/api/v1/payments', ['amount_jpy' => 100, 'currency' => 'BTC'])->json('id');
        $this->get('/pay/'.$live)->assertOk()->assertDontSee('テスト操作')->assertSee('bc1qtest');
        $this->post('/pay/'.$live.'/test/confirm')->assertNotFound();
    }

    public function test_signed_webhooks_follow_the_payment(): void
    {
        Http::fake(['https://shop.example.com/*' => Http::response('ok', 200)]);
        [$all, $secret] = $this->endpoint(['url' => 'https://shop.example.com/hooks/all']);
        [$some] = $this->endpoint(['url' => 'https://shop.example.com/hooks/confirmed', 'scope' => 'selected', 'events' => ['payment.confirmed']]);
        $this->endpoint(['url' => 'https://shop.example.com/hooks/live', 'mode' => 'live']);

        $test = $this->sandboxKey();
        $id = $this->api($test)->postJson('/api/v1/payments', ['amount_jpy' => 5500, 'currency' => 'BTC', 'metadata' => ['cart' => 'c1']])->json('id');
        $this->api($test)->postJson('/api/v1/test/payments/'.$id.'/confirm')->assertOk();

        $sent = Http::recorded()->map(fn ($pair) => $pair[0]);
        $types = $sent->filter(fn ($r) => $r->url() === 'https://shop.example.com/hooks/all')->map(fn ($r) => $r['type'])->values()->all();
        $this->assertSame(['payment.created', 'payment.currency_selected', 'payment.detected', 'payment.confirmed'], $types);
        $this->assertSame(['payment.confirmed'], $sent->filter(fn ($r) => $r->url() === 'https://shop.example.com/hooks/confirmed')->map(fn ($r) => $r['type'])->values()->all());
        $this->assertCount(0, $sent->filter(fn ($r) => str_ends_with($r->url(), '/live')));   // live endpoint gets no test events

        $confirmed = $sent->first(fn ($r) => $r->url() === 'https://shop.example.com/hooks/all' && $r['type'] === 'payment.confirmed');
        $this->assertTrue($this->verify($confirmed, $secret));
        $this->assertSame([false, $id, 'confirmed', ['cart' => 'c1']], [$confirmed['livemode'], $confirmed['data']['object']['id'],
            $confirmed['data']['object']['status'], $confirmed['data']['object']['metadata']]);
        $this->assertSame(4, WebhookDelivery::where('webhook_endpoint_id', $all->id)->where('status', 'succeeded')->count());

        // The same events through the API, per mode.
        $this->api($test)->getJson('/api/v1/events?limit=2')->assertOk()->assertJsonPath('data.0.type', 'payment.confirmed')->assertJsonPath('has_more', true);
        $this->api($test)->getJson('/api/v1/events/'.$confirmed['id'])->assertOk()->assertJsonPath('data.object.id', $id);
        $this->api(ApiKey::issue($this->merchant, null)[1])->getJson('/api/v1/events/'.$confirmed['id'])->assertNotFound();

        // Rotation: both secrets sign for 24 hours.
        $res = $this->actingAs($this->owner, 'merchant')->post('/merchant/api/webhooks/'.$all->public_id.'/rotate')->assertOk();
        preg_match('/whsec_[A-Za-z0-9]{32}/', $res->getContent(), $m);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/api/webhooks/'.$all->public_id.'/ping')->assertSessionHas('status');
        $ping = Http::recorded()->map(fn ($p) => $p[0])->last();
        $this->assertSame('ping', $ping['type']);
        $this->assertSame(2, substr_count($ping->header('MinaPay-Signature')[0], 'v1='));
        $this->assertStringContainsString(hash_hmac('sha256', explode(',', substr($ping->header('MinaPay-Signature')[0], 2))[0].'.'.$ping->body(), $m[0]), $ping->header('MinaPay-Signature')[0]);
        $this->assertStringContainsString(hash_hmac('sha256', explode(',', substr($ping->header('MinaPay-Signature')[0], 2))[0].'.'.$ping->body(), $secret), $ping->header('MinaPay-Signature')[0]);
    }

    public function test_failed_deliveries_are_retried_then_the_endpoint_is_stopped(): void
    {
        Http::fake(['*' => Http::response('down', 503)]);
        [$e] = $this->endpoint(['url' => 'https://shop.example.com/hooks']);
        $test = $this->sandboxKey();
        $this->api($test)->postJson('/api/v1/payments', ['amount_jpy' => 100])->assertCreated();
        $d = WebhookDelivery::first();
        $this->assertSame(['pending', 1, 503, 'http_status'], [$d->status, $d->attempts, $d->response_status, $d->error]);
        $this->assertEquals(now()->addMinute(), $d->next_attempt_at);
        $this->assertNotNull($e->fresh()->failing_since);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/api/webhooks/'.$e->public_id)->assertOk()->assertSee('再送待ち')->assertSee('送信に失敗しています');

        $deliverer = app(Deliverer::class);
        for ($i = 0; $i < 20 && $d->fresh()->status === 'pending'; $i++) {
            $this->travelTo($d->fresh()->next_attempt_at);
            $deliverer->runDue();
        }
        $d->refresh();
        $this->assertSame(['failed', 16], [$d->status, $d->attempts]);
        $this->assertTrue(now()->between(Carbon::parse('2026-12-12 12:00'), Carbon::parse('2026-12-13 12:00')));   // about 3 days

        // Still failing on day 5: the endpoint stops and the owner is told.
        $this->travelTo(Carbon::parse('2026-12-15 12:01:00'));
        $this->api($test)->postJson('/api/v1/payments', ['amount_jpy' => 100])->assertCreated();
        $this->assertSame('failing', $e->fresh()->disabled_reason);
        Mail::assertSent(WebhookDisabledMail::class, fn ($m) => $m->hasTo('shop@example.com'));
        $before = WebhookDelivery::count();
        $this->api($test)->postJson('/api/v1/payments', ['amount_jpy' => 100])->assertCreated();
        $this->assertSame($before, WebhookDelivery::count());   // a stopped endpoint gets nothing new

        // Fixed: the owner re-enables and resends one by hand.
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('ok', 200)]);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/api/webhooks/'.$e->public_id.'/toggle')->assertSessionHas('status');
        $this->assertNull($e->fresh()->disabled_at);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/api/webhooks/'.$e->public_id.'/deliveries/'.$d->id.'/redeliver')->assertSessionHas('status');
        $this->assertSame(['succeeded', 17], [$d->fresh()->status, $d->fresh()->attempts]);
        $this->assertNull($e->fresh()->failing_since);
    }

    public function test_internal_addresses_are_refused(): void
    {
        Http::fake();
        $this->dns->map['intranet.example.com'] = ['10.0.0.5'];
        $this->dns->map['meta.example.com'] = ['169.254.169.254'];
        foreach (['https://intranet.example.com/h', 'https://meta.example.com/h', 'https://127.0.0.1/h'] as $url) {
            $this->actingAs($this->owner, 'merchant')->post('/merchant/api/webhooks', ['url' => $url, 'mode' => 'test', 'scope' => 'all'])->assertSessionHasErrors('url');
        }
        $this->actingAs($this->owner, 'merchant')->post('/merchant/api/webhooks', ['url' => 'http://shop.example.com/h', 'mode' => 'test', 'scope' => 'all'])->assertSessionHasErrors('url');
        $this->assertSame(0, WebhookEndpoint::count());

        // The DNS answer changes after registration: checked again at every send.
        [$e] = $this->endpoint(['url' => 'https://shop.example.com/hooks']);
        $this->dns->map['shop.example.com'] = ['192.168.1.10'];
        $this->api($this->sandboxKey())->postJson('/api/v1/payments', ['amount_jpy' => 100])->assertCreated();
        Http::assertNothingSent();
        $this->assertSame('blocked_address', WebhookDelivery::first()->error);
    }

    public function test_only_owners_manage_endpoints_of_their_own_merchant(): void
    {
        Http::fake();
        $staff = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 's', 'email' => 'st@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $this->actingAs($staff, 'merchant')->post('/merchant/api/webhooks', ['url' => 'https://shop.example.com/h', 'mode' => 'test', 'scope' => 'all'])->assertForbidden();
        [$e] = $this->endpoint(['url' => 'https://shop.example.com/hooks', 'description' => 'EC']);
        $this->actingAs($staff, 'merchant')->get('/merchant/api/webhooks/'.$e->public_id)->assertOk()->assertDontSee('テスト送信');
        $this->actingAs($staff, 'merchant')->post('/merchant/api/webhooks/'.$e->public_id.'/rotate')->assertForbidden();

        $other = Merchant::create(['code' => 'M-0002', 'business_type' => 'corp', 'company' => '他社', 'store_name' => '他社の店', 'industry' => 'retail',
            'usage' => 'both', 'representative' => 'x', 'email' => 'o@example.com', 'phone' => '03-0000-0000', 'enabled_currencies' => ['BTC']]);
        $stranger = MerchantUser::create(['merchant_id' => $other->id, 'name' => 'o', 'email' => 'o@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($stranger, 'merchant')->get('/merchant/api/webhooks/'.$e->public_id)->assertNotFound();
        $this->actingAs($stranger, 'merchant')->delete('/merchant/api/webhooks/'.$e->public_id)->assertNotFound();

        $this->actingAs($this->owner, 'merchant')->put('/merchant/api/webhooks/'.$e->public_id, ['url' => 'https://shop.example.com/v2', 'scope' => 'selected', 'events' => []])
            ->assertSessionHasErrors('events');
        $this->actingAs($this->owner, 'merchant')->put('/merchant/api/webhooks/'.$e->public_id, ['url' => 'https://shop.example.com/v2', 'scope' => 'selected', 'events' => ['payment.confirmed']])
            ->assertSessionHas('status');
        $this->assertSame(['https://shop.example.com/v2', ['payment.confirmed']], [$e->fresh()->url, $e->fresh()->enabled_events]);
        $this->assertNotSame($e->fresh()->getRawOriginal('secret'), $e->fresh()->secret);   // stored encrypted
        $this->actingAs($this->owner, 'merchant')->delete('/merchant/api/webhooks/'.$e->public_id)->assertRedirect('/merchant/api');
        $this->assertSame(0, WebhookEndpoint::count());
        $this->assertSame(0, WebhookEvent::where('type', '!=', 'ping')->count());
    }
}
