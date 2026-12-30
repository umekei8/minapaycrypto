<?php

namespace Tests\Feature\Portal;

use App\Mail\PaymentLinkMail;
use App\Mail\PaymentReceiptMail;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Services\Payments\PaymentMonitor;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class PaymentLinkTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->user = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
    }

    private function form(array $over = []): array
    {
        return $over + ['amount_jpy' => 3240, 'title' => 'コーヒー豆 定期便', 'customer_email' => 'kana@example.com',
            'customer_name' => '佐藤 花子', 'honorific' => '様', 'expires' => '3d', 'reusable' => '0', 'message' => "いつもありがとうございます。\n12月分の公開講座です。", 'action' => 'send'];
    }

    private function link(array $over = []): PaymentLink
    {
        $this->actingAs($this->user, 'merchant')->post('/merchant/links', $this->form($over));

        return PaymentLink::latest('id')->firstOrFail();
    }

    public function test_merchant_creates_and_sends_a_link(): void
    {
        Mail::fake();
        $this->actingAs($this->user, 'merchant')->post('/merchant/links', $this->form(['customer_email' => '']))->assertSessionHasErrors('customer_email');
        $this->actingAs($this->user, 'merchant')->post('/merchant/links', $this->form(['amount_jpy' => 0]))->assertSessionHasErrors('amount_jpy');

        $res = $this->actingAs($this->user, 'merchant')->post('/merchant/links', $this->form());
        $l = PaymentLink::firstOrFail();
        $res->assertRedirect('/merchant/links/L-0001');
        $this->assertSame(['L-0001', 3240, false, 1, '2026-12-13 12:00'], [$l->number, $l->amount_jpy, $l->reusable, $l->send_count, $l->expires_at->format('Y-m-d H:i')]);
        $this->assertSame(24, strlen($l->token));
        Mail::assertSent(PaymentLinkMail::class, fn ($m) => $m->hasTo('kana@example.com') && str_contains($m->render(), '/l/'.$l->token) && str_contains($m->render(), '12月分の公開講座です。')
            && str_contains($m->render(), '佐藤 花子 様')
            && ! str_contains($m->render(), 'bc1qtest'));
        $this->assertNotNull(AuditLog::where('action', 'payment_link.created')->first());

        // link only: no mail
        $this->actingAs($this->user, 'merchant')->post('/merchant/links', $this->form(['customer_email' => '', 'customer_name' => '', 'action' => 'link']));
        $this->assertNull(PaymentLink::latest('id')->value('customer_name'));
        Mail::assertSentCount(1);
        $this->assertSame('L-0002', PaymentLink::latest('id')->value('number'));

        $this->actingAs($this->user, 'merchant')->get('/merchant/links')->assertOk()->assertSee('L-0001')->assertSee('kana@example.com')->assertSee('送信済');
        $this->actingAs($this->user, 'merchant')->get('/merchant/links?status=issued')->assertOk()->assertSee('L-0002')->assertDontSee('L-0001</a>', false);
        $this->actingAs($this->user, 'merchant')->get('/merchant/links/L-0001')->assertOk()->assertSee($l->url())->assertSee('佐藤 花子 様');

        $this->actingAs($this->user, 'merchant')->post('/merchant/links/L-0001/resend')->assertSessionHas('status');
        $this->assertSame(2, $l->fresh()->send_count);
    }

    public function test_links_are_blocked_for_terminal_only_merchants_and_without_wallets(): void
    {
        $this->merchant->update(['usage' => 'terminal']);
        $this->actingAs($this->user, 'merchant')->get('/merchant/links')->assertOk()->assertSee('オンライン決済のご利用がない契約です');
        $this->actingAs($this->user, 'merchant')->post('/merchant/links', $this->form())->assertSessionHas('error');
        $this->merchant->update(['usage' => 'online']);
        MerchantWallet::query()->delete();
        $this->actingAs($this->user, 'merchant')->post('/merchant/links', $this->form())->assertSessionHas('error');
        $this->assertSame(0, PaymentLink::count());
    }

    public function test_other_merchants_cannot_see_the_link(): void
    {
        Mail::fake();
        $l = $this->link();
        $other = Merchant::create(['code' => 'M-0002', 'business_type' => 'corp', 'company' => '他社', 'store_name' => '他社の店', 'industry' => 'retail',
            'usage' => 'both', 'representative' => 'x', 'email' => 'o@example.com', 'phone' => '03-0000-0000', 'enabled_currencies' => ['BTC']]);
        $u = MerchantUser::create(['merchant_id' => $other->id, 'name' => 'x', 'email' => 'o@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($u, 'merchant')->get("/merchant/links/{$l->number}")->assertNotFound();
        $this->actingAs($u, 'merchant')->post("/merchant/links/{$l->number}/disable")->assertNotFound();
        $this->actingAs($u, 'merchant')->get('/merchant/links')->assertDontSee($l->number);
    }

    public function test_customer_pays_through_a_one_time_link_and_gets_a_receipt(): void
    {
        Mail::fake();
        $l = $this->link();
        $this->get('/l/'.$l->token)->assertOk()->assertSee('テスト店')->assertSee('¥3,240')->assertSee('12月分の公開講座です。')->assertSee('BTC')
            ->assertSee('/terms/user', false)->assertSee('決済サービス利用規約');
        $this->get('/terms/user')->assertOk()->assertSee('みなペイ Crypto 決済サービス利用規約')->assertSee('第0.91版（案）')->assertSee('領収書の発行者は加盟店');
        $this->assertNotNull($l->fresh()->opened_at);
        $this->get('/l/wrong-token')->assertNotFound();

        $res = $this->post('/l/'.$l->token, ['currency' => 'BTC']);
        $p = Payment::firstOrFail();
        $res->assertRedirect('/pay/'.$p->public_id);
        $this->assertSame(['link', $l->id, 'awaiting_payment', 'コーヒー豆 定期便', 'kana@example.com'],
            [$p->channel, $p->payment_link_id, $p->status, $p->description, $p->customer_email]);
        $this->get('/pay/'.$p->public_id)->assertOk()->assertSee('bc1qtest')->assertSee('<svg', false);

        // opening the link again goes back to the same payment instead of a second one
        $this->post('/l/'.$l->token, ['currency' => 'ETH'])->assertRedirect('/pay/'.$p->public_id);
        $this->assertSame(1, Payment::count());

        // the chain confirms: the link is used up and the customer gets the receipt mail
        $sats = (int) (string) BigDecimal::of($p->crypto_amount)->withPointMovedRight(8)->toScale(0);
        Http::fake([
            'mempool.space/api/blocks/tip/height' => Http::response('900000'),
            'mempool.space/api/address/*' => Http::response([['txid' => 'tx1',
                'vin' => [['prevout' => ['scriptpubkey_address' => 'bc1qcustomer', 'value' => $sats + 1000]]],
                'vout' => [['scriptpubkey_address' => 'bc1qtest', 'value' => $sats]],
                'status' => ['confirmed' => true, 'block_height' => 900000, 'block_time' => now()->timestamp]]]),
        ]);
        $this->getJson('/pay/'.$p->public_id.'/status')->assertOk()->assertJson(['status' => 'confirmed']);
        Mail::assertSent(PaymentReceiptMail::class, fn ($m) => $m->hasTo('kana@example.com'));
        $this->assertNotNull($p->fresh()->receipt_sent_at);
        $this->assertSame('completed', $l->fresh()->status());
        $this->get('/l/'.$l->token)->assertOk()->assertSee('このお支払いは完了しています');
        $this->post('/l/'.$l->token, ['currency' => 'BTC'])->assertSessionHas('error');
        $this->get('/pay/'.$p->public_id)->assertOk()->assertSee('お支払いが完了しました')->assertSee('お支払い完了のメールを送信しました');

        // a second monitor pass does not send the receipt again
        app(PaymentMonitor::class)->check($p->fresh(), 'test');
        Mail::assertSent(PaymentReceiptMail::class, 1);
    }

    public function test_changing_the_currency_and_the_receipt_address_on_the_completion_page(): void
    {
        Mail::fake();
        $l = $this->link(['customer_email' => '', 'action' => 'link']);
        $this->post('/l/'.$l->token, ['currency' => 'XRP']);
        $p = Payment::firstOrFail();
        $this->post('/pay/'.$p->public_id.'/cancel')->assertRedirect('/l/'.$l->token);
        $this->assertSame('canceled', $p->fresh()->status);
        $this->post('/l/'.$l->token, ['currency' => 'BTC']);
        $this->assertSame(2, Payment::count());

        // receipt address given after completion, once
        $q = Payment::latest('id')->first();
        $q->forceFill(['status' => 'confirmed', 'received_amount' => $q->crypto_amount, 'confirmed_at' => now()])->save();
        $this->post('/pay/'.$q->public_id.'/receipt', ['email' => 'bad'])->assertSessionHasErrors('email');
        $this->post('/pay/'.$q->public_id.'/receipt', ['email' => 'me@example.com'])->assertSessionHas('status');
        Mail::assertSent(PaymentReceiptMail::class, fn ($m) => $m->hasTo('me@example.com'));
        $this->post('/pay/'.$q->public_id.'/receipt', ['email' => 'other@example.com'])->assertStatus(409);
    }

    public function test_printable_receipt_for_a_completed_payment(): void
    {
        Mail::fake();
        $l = $this->link();
        $this->post('/l/'.$l->token, ['currency' => 'BTC']);
        $p = Payment::firstOrFail();
        $this->get('/pay/'.$p->public_id.'/receipt')->assertNotFound();

        $p->forceFill(['status' => 'confirmed', 'received_amount' => $p->crypto_amount, 'confirmed_at' => now()])->save();
        $p->transactions()->create(['tx_hash' => 'abc123tx', 'amount' => $p->crypto_amount, 'detected_at' => now(), 'status' => 'confirmed']);
        $this->get('/pay/'.$p->public_id)->assertSee('/pay/'.$p->public_id.'/receipt', false);
        $this->get('/pay/'.$p->public_id.'/receipt?to='.urlencode('山田商事'))->assertOk()
            ->assertSee('領収書')->assertSee('山田商事 様')->assertSee('¥3,240')->assertSee('コーヒー豆 定期便')
            ->assertSee('テスト店')->assertSee('abc123tx')->assertSee($p->public_id);
        $this->get('/pay/'.$p->public_id.'/receipt?to='.str_repeat('あ', 80))->assertOk()->assertSee(str_repeat('あ', 60).' 様')
            ->assertDontSee(str_repeat('あ', 61));

        // terminal payments have no public pages
        $p->forceFill(['channel' => 'terminal'])->save();
        $this->get('/pay/'.$p->public_id.'/receipt')->assertNotFound();
    }

    public function test_expired_disabled_and_reusable_links(): void
    {
        Mail::fake();
        $l = $this->link(['expires' => '24h']);
        $this->travel(25)->hours();
        $this->assertSame('expired', $l->fresh()->status());
        $this->get('/l/'.$l->token)->assertSee('有効期限が切れています');
        $this->post('/l/'.$l->token, ['currency' => 'BTC'])->assertSessionHas('error');

        $this->actingAs($this->user, 'merchant')->post("/merchant/links/{$l->number}/extend", ['expires' => '7d'])->assertSessionHas('status');
        $this->assertSame('sent', $l->fresh()->status());
        $this->actingAs($this->user, 'merchant')->post("/merchant/links/{$l->number}/disable")->assertSessionHas('status');
        $this->assertSame('disabled', $l->fresh()->status());
        $this->post('/l/'.$l->token, ['currency' => 'BTC'])->assertSessionHas('error');

        // reusable: several customers, each with their own payment
        $this->rate('BTC', '15000000');
        $r = $this->link(['reusable' => '1', 'customer_email' => '', 'action' => 'link']);
        $this->post('/l/'.$r->token, ['currency' => 'BTC']);
        $this->post('/l/'.$r->token, ['currency' => 'BTC']);
        $this->assertSame(2, $r->payments()->count());
        $this->assertSame('0 / 無制限', $r->fresh()->usage());
    }

    public function test_terminal_payments_are_not_shown_on_public_pages(): void
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $this->get('/pay/'.$p->public_id)->assertNotFound();
        $this->getJson('/pay/'.$p->public_id.'/status')->assertNotFound();
    }

    public function test_customer_paid_fee_is_included_but_not_shown_before_paying(): void
    {
        Mail::fake();
        $this->merchant->update(['fee_payer' => 'customer']);
        $l = $this->link(['amount_jpy' => 10000]);
        // 1% fixture fee: ¥100 + 10% tax = ¥110
        $this->get('/l/'.$l->token)->assertSee('¥10,110')->assertDontSee('利用料')->assertDontSee('¥110');
    }
}
