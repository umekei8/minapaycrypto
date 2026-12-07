<?php

namespace Tests\Feature\Payments;

use App\Models\Merchant;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\RateSnapshot;
use App\Models\Setting;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentService;
use App\Services\Rates\RateService;
use Brick\Math\BigDecimal;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentCreationTest extends TestCase
{
    use RefreshDatabase;

    private Merchant $merchant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        $this->merchant = Merchant::create([
            'code' => 'M-0001', 'business_type' => 'corp', 'company' => '株式会社テスト', 'store_name' => 'テスト店',
            'industry' => 'retail', 'usage' => 'terminal', 'representative' => '山田', 'email' => 'shop@example.com',
            'phone' => '03-0000-0000', 'enabled_currencies' => ['BTC', 'ETH', 'SOL', 'XRP', 'JPYC'],
        ]);
        foreach (['BTC' => 'bc1qtest', 'ETH' => '0xabc', 'SOL' => 'SoLaddr', 'XRP' => 'rXRPaddr', 'JPYC' => '0xabc'] as $c => $a) {
            MerchantWallet::create(['merchant_id' => $this->merchant->id, 'currency' => $c, 'address' => $a]);
        }
        $this->rate('BTC', '15000000');
        $this->rate('ETH', '500000');
        $this->rate('SOL', '20000');
        $this->rate('XRP', '300');
    }

    private function rate(string $currency, string $rate, string $source = 'coingecko', int $ageSeconds = 0): void
    {
        RateSnapshot::create(['currency' => $currency, 'source' => $source, 'rate_jpy' => $rate, 'fetched_at' => now()->subSeconds($ageSeconds)]);
    }

    private function pay(array $input): Payment
    {
        return app(PaymentService::class)->create($this->merchant, $input, 'terminal');
    }

    public function test_rates_are_the_average_of_fresh_sources_and_jpyc_is_fixed(): void
    {
        $this->rate('BTC', '15200000', 'bitflyer');
        $this->rate('BTC', '99999999', 'coinmarketcap', 600);   // stale: ignored
        $r = app(RateService::class)->current('BTC');
        $this->assertSame('15100000.0000000000', $r['rate']);
        $this->assertSame(['bitflyer', 'coingecko'], $r['sources']);
        $this->assertSame('1.0000000000', app(RateService::class)->current('JPYC')['rate']);
    }

    public function test_refresh_stores_each_source_and_skips_failures(): void
    {
        Http::fake([
            'api.coingecko.com/*' => Http::response(['bitcoin' => ['jpy' => 15000000], 'ethereum' => ['jpy' => 500000.5], 'solana' => ['jpy' => 20000], 'ripple' => ['jpy' => 300.12]]),
            'api.bitflyer.com/*' => Http::sequence()->push(['ltp' => 15100000])->push(['ltp' => 501000])->push('', 404),
        ]);
        $this->assertSame(6, app(RateService::class)->refresh());
        $this->assertSame('300.1200000000', RateSnapshot::where('source', 'coingecko')->where('currency', 'XRP')->latest('id')->first()->rate_jpy);
        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'coinmarketcap'));   // no key: skipped
    }

    public function test_btc_payment_gets_rate_lock_and_a_unique_tail(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->assertSame('awaiting_payment', $p->status);
        // 5000 / 15,000,000 = 0.000333333… → rounded up to 0.00033334, plus a 1–99 satoshi tail.
        $tail = BigDecimal::of($p->crypto_amount)->minus('0.00033334')->multipliedBy(100_000_000)->toInt();
        $this->assertGreaterThanOrEqual(1, $tail);
        $this->assertLessThanOrEqual(99, $tail);
        $this->assertSame('bc1qtest', $p->pay_to_address);
        $this->assertSame(1, $p->required_confirmations);   // normal mode
        $this->assertEqualsWithDelta(900, now()->diffInSeconds($p->expires_at), 2);
        $this->assertSame(['requires_currency', 'awaiting_payment'], $p->statusLogs()->orderBy('id')->pluck('to')->all());
    }

    public function test_open_payments_to_one_address_never_share_an_amount(): void
    {
        $amounts = collect(range(1, 60))->map(fn () => $this->pay(['amount_jpy' => 1000, 'currency' => 'ETH'])->crypto_amount);
        $this->assertCount(60, $amounts->unique());
    }

    public function test_customer_paid_fee_and_markup(): void
    {
        Setting::create(['key' => 'rate_markup_percent', 'value' => '1']);
        $p = $this->pay(['amount_jpy' => 10000, 'fee_payer' => 'customer', 'currency' => 'XRP']);
        // fee 1% = 100 yen + 10% tax = 110 yen.
        $this->assertSame([110, 10110], [$p->fee_jpy, $p->total_jpy]);
        // 1% markup: applied rate 300 / 1.01, so 10110 yen → 34.0370 XRP (rounded up).
        $this->assertSame('34.0370', (string) BigDecimal::of($p->crypto_amount)->toScale(4));
        $this->assertNotNull($p->destination_tag);
    }

    public function test_xrp_tags_are_unique_and_fixed_tag_wallets_use_a_tail(): void
    {
        $tags = collect(range(1, 20))->map(fn () => $this->pay(['amount_jpy' => 1000, 'currency' => 'XRP'])->destination_tag);
        $this->assertCount(20, $tags->unique());

        MerchantWallet::where('currency', 'XRP')->update(['tag_required' => true, 'destination_tag' => 12345]);
        $a = $this->pay(['amount_jpy' => 1000, 'currency' => 'XRP']);
        $b = $this->pay(['amount_jpy' => 1000, 'currency' => 'XRP']);
        $this->assertSame([12345, 12345], [$a->destination_tag, $b->destination_tag]);
        $this->assertNotSame($a->crypto_amount, $b->crypto_amount);
    }

    public function test_sol_uses_a_reference_key_and_jpyc_a_tail(): void
    {
        $sol = $this->pay(['amount_jpy' => 2000, 'currency' => 'SOL']);
        $this->assertMatchesRegularExpression('/^[1-9A-HJ-NP-Za-km-z]{43,44}$/', $sol->sol_reference);
        $this->assertSame('0.1000', (string) BigDecimal::of($sol->crypto_amount)->toScale(4));

        $jpyc = $this->pay(['amount_jpy' => 2000, 'currency' => 'JPYC']);
        $tail = BigDecimal::of($jpyc->crypto_amount)->minus(2000)->multipliedBy(100)->toInt();
        $this->assertTrue($tail >= 1 && $tail <= 99);
    }

    public function test_payment_without_currency_waits_for_the_customer(): void
    {
        $p = $this->pay(['amount_jpy' => 3000, 'description' => 'ランチ']);
        $this->assertSame('requires_currency', $p->status);
        $this->assertNull($p->crypto_amount);
        $this->assertEqualsWithDelta(3600, now()->diffInSeconds($p->expires_at), 2);
        $p = app(PaymentService::class)->selectCurrency($p, 'btc', 'checkout');
        $this->assertSame(['awaiting_payment', 'BTC'], [$p->status, $p->currency]);
    }

    public function test_refusals(): void
    {
        $cases = [
            'wallet_not_registered' => function () {
                MerchantWallet::where('currency', 'SOL')->delete();
                $this->pay(['amount_jpy' => 1000, 'currency' => 'SOL']);
            },
            'currency_not_available' => function () {
                $this->merchant->update(['enabled_currencies' => ['BTC']]);
                $this->pay(['amount_jpy' => 1000, 'currency' => 'ETH']);
            },
            'invalid_amount' => fn () => $this->pay(['amount_jpy' => 0]),
            'rate_unavailable' => function () {
                RateSnapshot::query()->delete();
                Http::fake(['*' => Http::response('', 500)]);
                $this->merchant->update(['enabled_currencies' => ['BTC', 'ETH']]);
                $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
            },
            'merchant_suspended' => function () {
                $this->merchant->update(['status' => 'suspended']);
                $this->pay(['amount_jpy' => 1000]);
            },
        ];
        foreach ($cases as $code => $run) {
            try {
                $run();
                $this->fail("{$code}: no exception");
            } catch (PaymentException $e) {
                $this->assertSame($code, $e->errorCode);
            }
        }
    }

    public function test_cancel_only_before_money_is_detected(): void
    {
        $svc = app(PaymentService::class);
        $p = $svc->cancel($this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']), 'terminal');
        $this->assertSame('canceled', $p->status);

        $q = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $q->moveTo('detected', 'chain');
        $this->expectException(PaymentException::class);
        $svc->cancel($q, 'terminal');
    }
}
