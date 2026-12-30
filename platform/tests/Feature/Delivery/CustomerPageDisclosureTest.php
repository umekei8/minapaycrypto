<?php

namespace Tests\Feature\Delivery;

use App\Models\Payment;
use App\Models\Setting;
use App\Services\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/**
 * Customer-facing payment pages never show the merchant's receiving amount, the fee rate or the merchant's /
 * operator's private details; a fee paid by the customer appears only as a line of the price breakdown.
 */
class CustomerPageDisclosureTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);   // no chain or rate lookups leave the test
        $this->setUpMerchant();   // 1 % fee in the fixtures
        $this->merchant->update(['bank_account' => ['bank' => 'みなと銀行', 'bank_code' => '0001', 'branch' => '本店', 'branch_code' => '001',
            'type' => 'ordinary', 'number' => '7777777', 'holder' => 'ｶ)ﾃｽﾄ']]);
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => ['company' => '株式会社運営テスト', 'postal' => '100-0001', 'address' => '東京都千代田区1-1',
            'registration_number' => 'T1234567890123', 'bank' => 'テスト銀行 本店 普通 1234567']]);
    }

    private function online(array $input): Payment
    {
        return app(PaymentService::class)->create($this->merchant, $input + ['amount_jpy' => 10000], 'api');
    }

    /** Words that must never reach a customer page or the status JSON. */
    private function assertNothingPrivate(string $html, string $where): void
    {
        foreach (['手数料率', '1%', '1.0%', '0.01', '受取額', '入金予定', '9,890', '9,900', 'shop@example.com', '03-0000-0000', '山田',
            '7777777', '株式会社運営テスト', 'T1234567890123', '1234567'] as $word) {
            $this->assertStringNotContainsString($word, $html, "{$where} shows {$word}");
        }
    }

    /** 加盟店負担の決済では、お客様の支払画面に利用料・料率・加盟店の受取額・加盟店/運営の連絡先や口座が表示されない */
    public function test_merchant_paid_fee_is_invisible_to_the_customer(): void
    {
        $p = $this->online([]);
        $this->assertSame('requires_currency', $p->status);
        $html = $this->get('/pay/'.$p->public_id)->assertOk()->assertSee('¥10,000')->getContent();
        $this->assertStringNotContainsString('利用料', $html);
        $this->assertNothingPrivate($html, 'currency choice');

        $this->post('/pay/'.$p->public_id.'/currency', ['currency' => 'BTC'])->assertRedirect();
        $html = $this->get('/pay/'.$p->public_id)->assertOk()->assertSee('bc1qtest')->getContent();
        $this->assertStringNotContainsString('利用料', $html);
        $this->assertNothingPrivate($html, 'QR page');
        $this->assertNothingPrivate($this->get('/pay/'.$p->public_id.'/status')->assertOk()->getContent(), 'status JSON');
    }

    /** お客様負担の決済でも、お客様にはお支払い金額だけを表示し、利用料・その内訳・料率は表示しない */
    public function test_customer_paid_fee_is_never_shown_to_the_customer(): void
    {
        $this->merchant->update(['fee_payer' => 'customer']);
        $p = $this->online([]);
        $this->assertSame([10000, 110, 10110], [(int) $p->amount_jpy, (int) $p->fee_jpy, (int) $p->total_jpy]);   // 1 % + 10 % tax
        $res = $this->get('/pay/'.$p->public_id)->assertOk();
        $res->assertSeeInOrder(['お支払い金額', '¥10,110']);
        foreach (['利用料', '商品代金', '¥10,000', '¥110'] as $hidden) {
            $res->assertDontSee($hidden);
        }
        $this->post('/pay/'.$p->public_id.'/currency', ['currency' => 'BTC'])->assertRedirect();
        $this->get('/pay/'.$p->public_id)->assertOk()->assertSee('¥10,110')->assertDontSee('利用料')->assertDontSee('商品代金');
        $this->assertNothingPrivate($res->getContent(), 'customer-paid choice');
    }

    /** 完了後の領収書（画面・印刷用）にも料率・加盟店の受取額・口座が表示されない */
    public function test_receipt_shows_no_private_figures(): void
    {
        $p = $this->online(['currency' => 'BTC']);
        $p->forceFill(['status' => 'confirmed', 'received_amount' => $p->crypto_amount, 'confirmed_at' => now(),
            'fee_crypto' => Payment::feeFor((string) $p->crypto_amount, (string) $p->fee_rate, $p->amount_jpy, $p->total_jpy)])->save();
        $html = $this->get('/pay/'.$p->public_id)->assertOk()->assertSee('お支払いが完了しました')->getContent();
        $this->assertNothingPrivate($html, 'completed page');
        $paper = $this->get('/pay/'.$p->public_id.'/receipt')->assertOk()->getContent();
        $this->assertNothingPrivate($paper, 'printable receipt');
        $this->assertStringNotContainsString((string) $p->fee_crypto, $paper);
    }

    /** 端末で作った決済は、決済IDを知っていてもお客様向けWebページでは開けない */
    public function test_terminal_payments_are_not_public(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->get('/pay/'.$p->public_id)->assertNotFound();
        $this->get('/pay/'.$p->public_id.'/status')->assertNotFound();
        $this->get('/pay/'.$p->public_id.'/receipt')->assertNotFound();
    }
}
