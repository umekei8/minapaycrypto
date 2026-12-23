<?php

namespace Tests\Feature\UxShell;

use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\RateSnapshot;
use App\Services\Payments\PaymentService;
use App\Services\Wallets\AddressValidator;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The customer payment page: expiry, the XRP destination tag, the wallet-app button and the countdown. */
class PayPageTest extends TestCase
{
    use RefreshDatabase;

    private Merchant $merchant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->seed(MasterSeeder::class);
        $this->merchant = Merchant::create([
            'code' => 'M-0001', 'business_type' => 'corp', 'company' => 'Acme', 'store_name' => 'Acme Store', 'industry' => 'retail',
            'usage' => 'both', 'representative' => 'Smith', 'email' => 'shop@example.com', 'phone' => '03-0000-0000', 'enabled_currencies' => ['BTC', 'XRP'],
        ]);
        foreach (['BTC' => '15000000', 'XRP' => '300'] as $c => $r) {
            RateSnapshot::create(['currency' => $c, 'source' => 'coingecko', 'rate_jpy' => $r, 'fetched_at' => now()]);
        }
        MerchantWallet::create(['merchant_id' => $this->merchant->id, 'currency' => 'BTC', 'address' => 'bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh']);
    }

    private function payment(string $currency): Payment
    {
        return app(PaymentService::class)->create($this->merchant, ['amount_jpy' => 1000, 'currency' => $currency, 'description' => 'Order 1'], 'api');
    }

    public function test_an_open_payment_shows_the_countdown_by_the_qr_and_a_wallet_app_button(): void
    {
        $p = $this->payment('BTC');
        $html = $this->get(route('pay.show', $p).'?lang=ja')->assertOk()->getContent();
        // The countdown comes before the QR code (seen without scrolling on a phone), with the seconds left by the server.
        $this->assertLessThan(strpos($html, 'class="qrbox"'), strpos($html, 'class="paytop"'));
        $this->assertMatchesRegularExpression('/data-until="[^"]+" data-left="(8\d\d|900)"/', $html);
        $this->assertStringContainsString('送金をお待ちしています', $html);
        $this->assertStringContainsString('<a class="btn p w walletbtn" href="bitcoin:bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh?amount=', $html);
        $this->assertStringContainsString('ウォレットアプリで開く', $html);
        // At 0:00 the page script hides these and shows the warning.
        $this->assertStringContainsString('<div data-expire-hide>', $html);
        $this->assertMatchesRegularExpression('#<div class="payexp" data-expire-show role="alert" hidden><b>有効期限が切れました。送金しないでください。</b>#u', $html);

        $this->get(route('pay.show', $p).'?lang=en')->assertOk()->assertSee('Open in wallet app')->assertSee('Waiting for your transfer')
            ->assertSee('This payment has expired. Do not send any funds.');
    }

    public function test_a_payment_past_its_time_but_still_open_shows_the_expired_state_instead_of_the_qr(): void
    {
        $p = $this->payment('BTC');
        $this->travelTo($p->expires_at->copy()->addSeconds(5));
        $this->assertSame('awaiting_payment', $p->fresh()->status);   // the monitor has not closed it yet

        $html = $this->get(route('pay.show', $p).'?lang=ja')->assertOk()->getContent();
        $this->assertStringContainsString('有効期限が切れました。送金しないでください。', $html);
        $this->assertStringNotContainsString('class="qrbox"', $html);
        $this->assertStringNotContainsString('bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh', $html);
        $this->assertStringNotContainsString('data-copy', $html);
        $this->assertStringNotContainsString('<div class="big">', $html);   // nor the amount to send
        $this->assertStringContainsString('このお支払いを取り消す', $html);

        $this->get(route('pay.show', $p).'?lang=en')->assertOk()->assertSee('This payment has expired. Do not send any funds.')->assertDontSee('qrbox', false);
    }

    public function test_a_tag_fixed_by_the_merchants_wallet_must_be_entered(): void
    {
        MerchantWallet::create(['merchant_id' => $this->merchant->id, 'currency' => 'XRP', 'address' => 'rExchangeDeposit1111111111111', 'tag_required' => true, 'destination_tag' => 778899]);
        $p = $this->payment('XRP');
        $this->assertSame(778899, (int) $p->destination_tag);

        $html = $this->get(route('pay.show', $p).'?lang=ja')->assertOk()->getContent();
        $this->assertStringContainsString('宛先タグ（メモ）を必ず入力してください。入力しないと着金を確認できません。', $html);
        $this->assertStringNotContainsString('入力できない場合は、送金数量を端数まで正確に送れば確認できます', $html);
        $this->assertStringContainsString('778899', $html);
        // The bare XRP address is no wallet URI: no wallet-app button.
        $this->assertStringNotContainsString('walletbtn', $html);

        $this->get(route('pay.show', $p).'?lang=en')->assertOk()->assertSee('You must enter the destination tag (memo).');
    }

    public function test_a_tag_assigned_to_the_payment_keeps_the_optional_wording(): void
    {
        MerchantWallet::create(['merchant_id' => $this->merchant->id, 'currency' => 'XRP', 'address' => 'rOwnWallet111111111111111111']);
        $p = $this->payment('XRP');
        $this->assertNotNull($p->destination_tag);

        $html = $this->get(route('pay.show', $p).'?lang=ja')->assertOk()->getContent();
        $this->assertStringContainsString('入力できない場合は、送金数量を端数まで正確に送れば確認できます', $html);
        $this->assertStringNotContainsString('宛先タグ（メモ）を必ず入力してください。', $html);
    }

    public function test_language_and_terms_links_are_large_enough_to_tap(): void
    {
        $html = $this->get(route('pay.show', $this->payment('BTC')))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<nav class="pfoot" data-lang-switch#', $html);
        $this->assertMatchesRegularExpression('#<p class="pfoot"[^>]*><a href="[^"]+terms/user"#', $html);
        $this->assertMatchesRegularExpression('/\.pfoot a,\.pfoot b\{[^}]*min-height:40px/', file_get_contents(public_path('css/mp.css')));
    }

    public function test_the_english_link_page_says_the_expiry_is_japan_time(): void
    {
        Mail::fake();
        $user = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'Smith', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($user, 'merchant')->post('/merchant/links', ['amount_jpy' => 3240, 'title' => 'Beans', 'customer_email' => 'kana@example.com',
            'expires' => '3d', 'reusable' => '0', 'message' => '', 'action' => 'send']);
        $link = PaymentLink::latest('id')->firstOrFail();

        $this->get(route('pay.link', $link->token).'?lang=en')->assertOk()->assertSee('Link valid until: 2026-12-13 12:00 (JST)');
        $this->get(route('pay.link', $link->token).'?lang=ja')->assertOk()->assertSee('有効期限：2026-12-13 12:00')->assertDontSee('(JST)');
    }

    public function test_address_typed_with_a_capital_first_letter_gets_a_hint(): void
    {
        $v = app(AddressValidator::class);
        $hint = '先頭の文字が大文字になっていないかご確認ください';
        $this->assertStringContainsString($hint, (string) $v->error('BTC', 'Bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh'));
        $this->assertStringContainsString($hint, (string) $v->error('XRP', 'RDemoXRPLedger11111111111111111'));
        $this->assertStringContainsString($hint, (string) $v->error('ETH', '0X52908400098527886E0F7030069857D2E4169EE7'));
        $this->assertNull($v->error('BTC', 'bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh'));
        $this->assertNull($v->error('BTC', 'BC1QXY2KGDYGJRSQTZQ2N0YRF2493P83KKFJHX0WLH'));   // all capitals is valid bech32
        $this->assertStringNotContainsString($hint, (string) $v->error('XRP', 'rNotAValidAddress'));
    }
}
