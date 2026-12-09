<?php

namespace Tests\Feature\Api;

use App\Models\ApiKey;
use App\Models\ApiRequest;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\RateSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class MerchantApiTest extends TestCase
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
    }

    private function key(?Merchant $m = null): string
    {
        return ApiKey::issue($m ?? $this->merchant, null)[1];
    }

    private function api(string $key): static
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json']);
    }

    private function plainKey(string $html): string
    {
        preg_match('/sk_live_[A-Za-z0-9]{40}/', $html, $m);
        $this->assertNotEmpty($m, 'the new key is shown once');

        return $m[0];
    }

    public function test_ip_allowlist_per_key(): void
    {
        $plain = $this->plainKey($this->actingAs($this->owner, 'merchant')->post('/merchant/api/keys')->assertOk()->getContent());
        $key = ApiKey::firstOrFail();
        $staff = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 's', 'email' => 'st@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $this->actingAs($staff, 'merchant')->post("/merchant/api/keys/{$key->id}/ips", ['ips' => '203.0.113.10'])->assertForbidden();

        // invalid entries are refused and nothing changes
        $this->actingAs($this->owner, 'merchant')->post("/merchant/api/keys/{$key->id}/ips", ['ips' => "203.0.113.10\nexample.com\n10.0.0.0/99"])
            ->assertSessionHasErrors('ips');
        $this->assertNull($key->fresh()->allowed_ips);
        $this->actingAs($this->owner, 'merchant')->post("/merchant/api/keys/{$key->id}/ips", ['ips' => implode("\n", array_map(fn ($i) => "203.0.113.$i", range(1, 21)))])
            ->assertSessionHasErrors('ips');

        $this->actingAs($this->owner, 'merchant')->post("/merchant/api/keys/{$key->id}/ips", ['ips' => "203.0.113.10, 198.51.100.0/24\n2001:db8::/32 203.0.113.10"])
            ->assertSessionHas('status');
        $this->assertSame(['203.0.113.10', '198.51.100.0/24', '2001:db8::/32'], $key->fresh()->allowed_ips);
        $this->assertDatabaseHas('audit_logs', ['action' => 'api_key.ips_changed']);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/api')->assertOk()->assertSee('3件に制限')->assertSee('198.51.100.0/24');

        $this->api($plain)->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->getJson('/api/v1/account')
            ->assertStatus(403)->assertJsonPath('error.code', 'ip_not_allowed');
        $this->assertSame('ip_not_allowed', ApiRequest::latest('id')->first()->error_code);
        $this->api($plain)->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])->getJson('/api/v1/account')->assertOk();
        $this->api($plain)->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->getJson('/api/v1/account')->assertOk();
        // a forwarded header does not get around the check
        $this->api($plain)->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->withHeaders(['X-Forwarded-For' => '203.0.113.10'])
            ->getJson('/api/v1/account')->assertStatus(403);

        // a rotated key keeps the allowlist
        $this->actingAs($this->owner, 'merchant')->post('/merchant/api/keys')->assertOk();
        $this->assertSame(['203.0.113.10', '198.51.100.0/24', '2001:db8::/32'], ApiKey::latest('id')->first()->allowed_ips);

        // emptying it lifts the restriction
        $this->actingAs($this->owner, 'merchant')->post("/merchant/api/keys/{$key->id}/ips", ['ips' => ''])->assertSessionHas('status');
        $this->assertNull($key->fresh()->allowed_ips);
        $this->api($plain)->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->getJson('/api/v1/account')->assertOk();
    }

    public function test_owner_issues_rotates_and_revokes_keys(): void
    {
        $staff = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 's', 'email' => 'st@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $this->actingAs($staff, 'merchant')->post('/merchant/api/keys')->assertForbidden();

        $first = $this->plainKey($this->actingAs($this->owner, 'merchant')->post('/merchant/api/keys')->assertOk()->getContent());
        $this->assertSame(hash('sha256', $first), ApiKey::first()->key_hash);   // stored as a hash only
        $this->actingAs($this->owner, 'merchant')->get('/merchant/api')->assertOk()->assertDontSee($first)->assertSee(substr($first, -4));

        // Rotation: the old key keeps working for 24 hours.
        $second = $this->plainKey($this->actingAs($this->owner, 'merchant')->post('/merchant/api/keys')->assertOk()->getContent());
        $this->api($first)->getJson('/api/v1/account')->assertOk();
        $this->travel(25)->hours();
        $this->api($first)->getJson('/api/v1/account')->assertStatus(401)->assertJsonPath('error.type', 'authentication_error');
        $this->api($second)->getJson('/api/v1/account')->assertOk()->assertJson(['object' => 'account', 'id' => 'M-0001']);

        $key = ApiKey::whereNull('expires_at')->first();
        $this->actingAs($this->owner, 'merchant')->post('/merchant/api/keys/'.$key->id.'/revoke')->assertSessionHas('status');
        $this->api($second)->getJson('/api/v1/account')->assertStatus(401);
    }

    public function test_create_get_list_and_cancel_payments(): void
    {
        $key = $this->key();
        $this->getJson('/api/v1/payments')->assertStatus(401)->assertJsonPath('error.code', 'invalid_api_key')->assertHeader('Request-Id');
        $this->api($key)->postJson('/api/v1/payments', ['amount_jpy' => 'x'])->assertStatus(400)
            ->assertJsonPath('error.type', 'invalid_request_error')->assertJsonPath('error.param', 'amount_jpy');
        $this->api($key)->postJson('/api/v1/payments', ['amount_jpy' => 0])->assertStatus(400)->assertJsonPath('error.code', 'invalid_amount');
        $this->api($key)->postJson('/api/v1/payments', ['amount_jpy' => 100, 'currency' => 'DOGE'])->assertStatus(400)->assertJsonPath('error.code', 'currency_not_available');
        $this->api($key)->postJson('/api/v1/payments', ['amount_jpy' => 100, 'metadata' => [str_repeat('k', 41) => 'v']])->assertStatus(400)->assertJsonPath('error.param', 'metadata');

        $res = $this->api($key)->postJson('/api/v1/payments', ['amount_jpy' => 5500, 'description' => 'オリジナルTシャツ', 'order_id' => '10023',
            'customer_email' => 'buyer@example.com', 'success_url' => 'https://shop.example.com/thanks', 'cancel_url' => 'https://shop.example.com/cart',
            'metadata' => ['cart_id' => 'c_88721']])->assertCreated();
        $id = $res->json('id');
        $res->assertJson(['object' => 'payment', 'status' => 'requires_currency', 'amount_jpy' => 5500, 'channel' => 'api', 'order_id' => '10023',
            'metadata' => ['cart_id' => 'c_88721'], 'checkout_url' => route('pay.show', $id)]);

        // Currency given by the site: the customer goes straight to the amount to send.
        $this->travel(1)->seconds();
        $btc = $this->api($key)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'btc'])->assertCreated()
            ->assertJson(['status' => 'awaiting_payment', 'currency' => 'BTC'])->json('id');

        $this->api($key)->getJson('/api/v1/payments/'.$id)->assertOk()->assertJson(['id' => $id, 'customer_email' => 'buyer@example.com']);
        $this->api($key)->getJson('/api/v1/payments/pay_nope')->assertNotFound()->assertJsonPath('error.code', 'resource_missing');

        // List: newest first, cursors and filters.
        $this->api($key)->getJson('/api/v1/payments?limit=1')->assertOk()->assertJson(['object' => 'list', 'has_more' => true])->assertJsonPath('data.0.id', $btc);
        $this->api($key)->getJson('/api/v1/payments?limit=1&starting_after='.$btc)->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('has_more', false);
        $this->api($key)->getJson('/api/v1/payments?ending_before='.$id)->assertOk()->assertJsonPath('data.0.id', $btc);
        $this->api($key)->getJson('/api/v1/payments?status=awaiting_payment')->assertOk()->assertJsonCount(1, 'data');
        $this->api($key)->getJson('/api/v1/payments?order_id=10023')->assertOk()->assertJsonCount(1, 'data');
        $this->api($key)->getJson('/api/v1/payments?created[gte]='.now()->addMinute()->timestamp)->assertOk()->assertJsonCount(0, 'data');
        $this->api($key)->getJson('/api/v1/payments?created[gte]='.urlencode('2026-12-10T03:00:00Z'))->assertOk()->assertJsonCount(2, 'data');
        $this->api($key)->getJson('/api/v1/payments?created[lt]='.urlencode('2026-12-10T03:00:00Z'))->assertOk()->assertJsonCount(0, 'data');
        $this->api($key)->getJson('/api/v1/payments?status=bogus')->assertStatus(400);

        $this->api($key)->postJson('/api/v1/payments/'.$btc.'/cancel')->assertOk()->assertJson(['status' => 'canceled']);
        $this->api($key)->postJson('/api/v1/payments/'.$btc.'/cancel')->assertStatus(422)->assertJsonPath('error.code', 'payment_not_cancelable');

        // Other merchants' payments do not exist for this key.
        $other = Merchant::create(['code' => 'M-0002', 'business_type' => 'corp', 'company' => '他社', 'store_name' => '他社の店', 'industry' => 'retail',
            'usage' => 'both', 'representative' => 'x', 'email' => 'o@example.com', 'phone' => '03-0000-0000', 'enabled_currencies' => ['BTC']]);
        $otherKey = $this->key($other);
        $this->api($otherKey)->getJson('/api/v1/payments/'.$id)->assertNotFound();
        $this->api($otherKey)->getJson('/api/v1/payments')->assertOk()->assertJsonCount(0, 'data');

        $this->api($key)->getJson('/api/v1/rates')->assertOk()->assertJsonPath('object', 'rate_set')->assertJsonStructure(['rates' => ['BTC' => ['rate_jpy']]]);

        // Call log: no bodies, just what happened.
        $log = ApiRequest::where('merchant_id', $this->merchant->id)->orderBy('id')->first();
        $this->assertSame([400, 'POST'], [(int) $log->status, $log->method]);
        $this->assertStringStartsWith('req_', $log->request_id);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/api')->assertOk()->assertSee($log->request_id);
    }

    public function test_idempotency_key_replays_the_first_result(): void
    {
        $key = $this->key();
        $h = ['Idempotency-Key' => 'order-10023'];
        $a = $this->api($key)->withHeaders($h)->postJson('/api/v1/payments', ['amount_jpy' => 5500])->assertCreated();
        $b = $this->api($key)->withHeaders($h)->postJson('/api/v1/payments', ['amount_jpy' => 5500])->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($a->json('id'), $b->json('id'));
        $this->assertSame(1, Payment::count());
        $this->api($key)->withHeaders($h)->postJson('/api/v1/payments', ['amount_jpy' => 6000])->assertStatus(409)->assertJsonPath('error.code', 'idempotency_conflict');
        $this->travel(25)->hours();
        $this->api($key)->withHeaders($h)->postJson('/api/v1/payments', ['amount_jpy' => 6000])->assertCreated();
        $this->assertSame(2, Payment::count());
    }

    public function test_suspended_merchants_and_rate_failures(): void
    {
        $key = $this->key();
        Http::fake(['*' => Http::response('', 500)]);
        RateSnapshot::query()->delete();
        $this->api($key)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'BTC'])->assertStatus(503)->assertJsonPath('error.code', 'rate_unavailable');
        $this->assertSame(0, Payment::count());   // no half-made payment

        $this->merchant->update(['status' => 'suspended']);
        $this->api($key)->getJson('/api/v1/account')->assertStatus(403)->assertJsonPath('error.code', 'merchant_suspended');
    }

    public function test_customer_checkout_for_an_api_payment(): void
    {
        $key = $this->key();
        $id = $this->api($key)->postJson('/api/v1/payments', ['amount_jpy' => 5500, 'description' => 'Tシャツ',
            'success_url' => 'https://shop.example.com/thanks', 'cancel_url' => 'https://shop.example.com/cart'])->json('id');
        $this->get('/pay/'.$id)->assertOk()->assertSee('支払う暗号資産を選択')->assertSee('お支払いをやめて');
        $this->post('/pay/'.$id.'/currency', ['currency' => 'BTC'])->assertRedirect('/pay/'.$id);
        $p = Payment::where('public_id', $id)->first();
        $this->assertSame(['awaiting_payment', 'BTC'], [$p->status, $p->currency]);
        $this->get('/pay/'.$id)->assertOk()->assertSee('bc1qtest')->assertSee('このお支払いを取り消す')->assertDontSee('通貨を変える');
        $this->post('/pay/'.$id.'/currency', ['currency' => 'ETH'])->assertRedirect('/pay/'.$id);
        $this->assertSame('BTC', $p->fresh()->currency);

        $p->forceFill(['status' => 'confirmed', 'received_amount' => $p->crypto_amount, 'confirmed_at' => now()])->save();
        $this->get('/pay/'.$id)->assertOk()->assertSee('https://shop.example.com/thanks');

        // Canceling before paying returns to the shop's cancel_url.
        $id2 = $this->api($key)->postJson('/api/v1/payments', ['amount_jpy' => 100, 'cancel_url' => 'https://shop.example.com/cart'])->json('id');
        $this->post('/pay/'.$id2.'/cancel')->assertRedirect('https://shop.example.com/cart');
        $this->assertSame('canceled', Payment::where('public_id', $id2)->value('status'));
    }
}
