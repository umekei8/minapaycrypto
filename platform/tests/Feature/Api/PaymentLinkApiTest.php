<?php

namespace Tests\Feature\Api;

use App\Mail\PaymentLinkMail;
use App\Models\ApiKey;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Services\Payments\PaymentLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class PaymentLinkApiTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $owner;

    private string $test;

    private string $live;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
        $this->test = ApiKey::issue($this->merchant, null, false)[1];
        $this->live = ApiKey::issue($this->merchant, null)[1];
        Mail::fake();
    }

    private function api(string $key): static
    {
        return $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json']);
    }

    public function test_live_links_are_the_portal_links(): void
    {
        $url = '/api/v1/payment_links';
        $this->api($this->live)->postJson($url, ['amount_jpy' => 3000])->assertStatus(400)->assertJsonPath('error.param', 'description');
        $this->api($this->live)->postJson($url, ['amount_jpy' => 3000, 'description' => 'x', 'expires_at' => '2027-02-01T00:00:00+09:00'])
            ->assertStatus(400)->assertJsonPath('error.param', 'expires_at');

        $res = $this->api($this->live)->withHeaders(['Idempotency-Key' => 'pl-1'])->postJson($url, ['amount_jpy' => 3000, 'description' => 'オリジナルTシャツ',
            'customer_email' => 'buyer@example.com', 'customer_name' => '株式会社テスト', 'honorific' => '御中', 'message' => 'ご注文ありがとうございます', 'metadata' => ['order' => '10023']])
            ->assertCreated()->assertJson(['object' => 'payment_link', 'number' => 'L-0001', 'status' => 'active', 'amount_jpy' => 3000,
                'description' => 'オリジナルTシャツ', 'reusable' => false, 'completed_count' => 0, 'metadata' => ['order' => '10023'], 'customer_name' => '株式会社テスト', 'honorific' => '御中',
                'expires_at' => '2026-12-17T12:00:00+09:00', 'sent_at' => '2026-12-10T12:00:00+09:00', 'livemode' => true]);
        $id = $res->json('id');
        $this->assertStringStartsWith('plink_', $id);
        Mail::assertSent(PaymentLinkMail::class, fn ($m) => str_contains($m->render(), '株式会社テスト 御中'));
        $this->api($this->live)->withHeaders(['Idempotency-Key' => 'pl-1'])->postJson($url, ['amount_jpy' => 3000, 'description' => 'オリジナルTシャツ',
            'customer_email' => 'buyer@example.com', 'customer_name' => '株式会社テスト', 'honorific' => '御中', 'message' => 'ご注文ありがとうございます', 'metadata' => ['order' => '10023']])->assertHeader('Idempotent-Replayed', 'true');
        Mail::assertSent(PaymentLinkMail::class, 1);
        Mail::assertSent(PaymentLinkMail::class, fn ($m) => $m->locale === 'ja');
        $this->assertSame('ja', $res->json('locale'));

        // The customer pays through the link page.
        $link = PaymentLink::first();
        $this->get($res->json('url'))->assertOk()->assertDontSee('テストモード');
        $this->post(route('pay.start', $link->token), ['currency' => 'BTC'])->assertRedirect();
        Payment::first()->moveTo('confirmed', 'test', ['received_amount' => Payment::first()->crypto_amount, 'confirmed_at' => now()]);
        $this->api($this->live)->getJson("{$url}/{$id}")->assertOk()->assertJson(['status' => 'completed', 'completed_count' => 1])
            ->assertJsonCount(1, 'payments')->assertJsonPath('payments.0.status', 'confirmed');

        // The portal sees it; a test key does not.
        $this->actingAs($this->owner, 'merchant')->get('/merchant/links/L-0001')->assertOk();
        $this->api($this->test)->getJson("{$url}/{$id}")->assertNotFound();

        $two = $this->api($this->live)->postJson($url, ['amount_jpy' => 500, 'description' => '寄付', 'reusable' => true,
            'expires_at' => '2027-01-09T12:00:00+09:00'])->assertCreated()->assertJson(['number' => 'L-0002', 'reusable' => true, 'sent_at' => null])->json('id');
        $this->api($this->live)->getJson($url)->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $two);
        $this->api($this->live)->getJson("{$url}?limit=1&starting_after={$two}")->assertJsonPath('data.0.id', $id)->assertJsonPath('has_more', false);
        $this->api($this->live)->postJson("{$url}/{$two}/deactivate")->assertOk()->assertJsonPath('status', 'deactivated');
        $this->post(route('pay.start', PaymentLink::where('public_id', $two)->value('token')), ['currency' => 'BTC'])->assertSessionHas('error');
    }

    public function test_test_links_make_test_payments_and_stay_out_of_the_portal(): void
    {
        $res = $this->api($this->test)->postJson('/api/v1/payment_links', ['amount_jpy' => 2000, 'description' => 'テスト商品', 'customer_email' => 'buyer@example.com'])
            ->assertCreated()->assertJson(['livemode' => false, 'sent_at' => null]);
        $this->assertStringStartsWith('T-', $res->json('number'));
        Mail::assertNothingSent();

        $link = PaymentLink::anyMode()->first();
        $this->get($res->json('url'))->assertOk()->assertSee('テストモード');
        $this->post(route('pay.start', $link->token), ['currency' => 'ETH'])->assertRedirect();
        $p = Payment::anyMode()->first();
        $this->assertSame([false, $link->id], [(bool) $p->livemode, $p->payment_link_id]);

        $this->actingAs($this->owner, 'merchant')->get('/merchant/links')->assertOk()->assertDontSee($res->json('number'));
        $this->actingAs($this->owner, 'merchant')->get('/merchant/links/'.$res->json('number'))->assertNotFound();
        $this->api($this->live)->getJson('/api/v1/payment_links')->assertJsonCount(0, 'data');

        // Live numbering is not affected by test links.
        $this->api($this->live)->postJson('/api/v1/payment_links', ['amount_jpy' => 100, 'description' => 'x'])->assertJsonPath('number', 'L-0001');
    }

    public function test_link_mail_in_english(): void
    {
        Mail::fake();
        $url = '/api/v1/payment_links';
        // English: the mail and the page it opens.
        $this->api($this->live)->postJson($url, ['amount_jpy' => 3000, 'description' => 'T-shirt', 'customer_email' => 'en@example.com', 'locale' => 'fr'])
            ->assertStatus(400)->assertJsonPath('error.param', 'locale');
        $en = $this->api($this->live)->postJson($url, ['amount_jpy' => 3000, 'description' => 'T-shirt', 'customer_email' => 'en@example.com', 'locale' => 'en'])
            ->assertCreated()->assertJsonPath('locale', 'en');
        Mail::assertSent(PaymentLinkMail::class, fn ($m) => $m->hasTo('en@example.com') && $m->locale === 'en'
            && str_contains($m->render(), 'Pay now') && str_contains($m->render(), '?lang=en') && ! str_contains($m->render(), 'お支払いはこちら'));
        $this->get(parse_url($en->json('url'), PHP_URL_PATH).'?lang=en')->assertOk()->assertSee('lang="en"', false);
        // a payment started from the link keeps its language for the receipt
        $link = PaymentLink::anyMode()->where('public_id', $en->json('id'))->firstOrFail();
        $this->rate('BTC', '15000000');
        $this->assertSame('en', app(PaymentLinks::class)->start($link, 'BTC')->locale);
    }

    public function test_a_failed_mail_keeps_the_link_and_a_retry_does_not_make_a_second_one(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp refused'));
        $body = ['amount_jpy' => 3000, 'description' => 'Tシャツ', 'customer_email' => 'buyer@example.com'];
        $this->api($this->live)->withHeaders(['Idempotency-Key' => 'mail-fail'])->postJson('/api/v1/payment_links', $body)
            ->assertCreated()->assertJsonPath('sent_at', null);
        $this->api($this->live)->withHeaders(['Idempotency-Key' => 'mail-fail'])->postJson('/api/v1/payment_links', $body)
            ->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, PaymentLink::count());
    }
}
