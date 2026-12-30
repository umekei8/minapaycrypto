<?php

namespace Tests\Feature\Payments;

use App\Http\Presenters\PaymentPresenter;
use App\Models\Currency;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentService;
use App\Services\Rates\RateService;
use App\Services\Wallets\AddressValidator;
use App\Support\Chains;
use App\Support\PaymentView;
use Brick\Math\BigDecimal;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** USDC (Circle, ERC-20 on Ethereum): offered only where USDC_ENABLED is set. */
class UsdcTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private const MAINNET = '0xA0b86991c6218b36c1d19D4a2e9Eb0cE3606eB48';

    private const SEPOLIA = '0x1c7D4B196Cb0C7B01d743Fbc6116a902379C7238';

    private function enableUsdc(): void
    {
        config(['chains.usdc_enabled' => true]);
        $this->setUpMerchant();
        $this->merchant->update(['enabled_currencies' => [...$this->merchant->enabled_currencies, 'USDC']]);
        $this->merchant->wallets()->create(['currency' => 'USDC', 'address' => '0x00000000000000000000000000000000000000aa']);
        $this->rate('USDC', '155.20');
    }

    public function test_off_unless_enabled_and_never_offered_then(): void
    {
        $this->setUpMerchant();
        $usdc = Currency::where('code', 'USDC')->firstOrFail();
        $this->assertFalse($usdc->enabled);
        $this->assertSame(['ethereum', 4, self::MAINNET], [$usdc->network, $usdc->decimals, $usdc->contract_address]);
        $this->assertNotContains('USDC', PaymentView::coins());

        // Even listed in the merchant's settings, a disabled currency cannot be paid in.
        $this->merchant->update(['enabled_currencies' => [...$this->merchant->enabled_currencies, 'USDC']]);
        $this->rate('USDC', '155.20');
        $this->expectException(PaymentException::class);
        $this->pay(['amount_jpy' => 2000, 'currency' => 'USDC']);
    }

    public function test_an_empty_master_falls_back_to_the_long_standing_set(): void
    {
        // The API reference and OpenAPI are built from coins(): never with an empty currency list.
        $this->assertSame(0, Currency::count());
        $this->assertSame(['BTC', 'ETH', 'SOL', 'XRP', 'JPYC'], PaymentView::coins());
    }

    public function test_the_seeder_follows_the_setting_on_every_deploy(): void
    {
        config(['chains.usdc_enabled' => true]);
        $this->seed(MasterSeeder::class);
        $this->assertTrue(Currency::where('code', 'USDC')->value('enabled'));
        $this->assertSame(['BTC', 'ETH', 'SOL', 'XRP', 'JPYC', 'USDC', 'USDT'], PaymentView::coins());
        $this->assertSame(['BTC', 'ETH', 'SOL', 'XRP', 'JPYC', 'USDC'], PaymentView::publicCoins());

        config(['chains.usdc_enabled' => false]);
        $this->seed(MasterSeeder::class);
        $this->assertFalse(Currency::where('code', 'USDC')->value('enabled'));
        $this->assertTrue(Currency::where('code', 'JPYC')->value('enabled'));   // the others are left as they are
    }

    public function test_amount_has_a_tail_in_4_decimals_and_the_qr_uses_6_on_chain(): void
    {
        $this->enableUsdc();
        $p = $this->pay(['amount_jpy' => 2000, 'currency' => 'USDC']);
        $this->assertSame(['awaiting_payment', 'ethereum', '0x00000000000000000000000000000000000000aa'], [$p->status, $p->network, $p->pay_to_address]);
        $base = PaymentService::estimate($p->total_jpy, '155.20', 4);   // the applied rate, before the tail
        $tail = BigDecimal::of($p->crypto_amount)->minus($base)->multipliedBy(10000)->toInt();
        $this->assertTrue($tail >= 1 && $tail <= 99, "tail {$tail}");

        $units = (string) BigDecimal::of($p->crypto_amount)->withPointMovedRight(6)->toScale(0);
        $this->assertSame('ethereum:'.self::MAINNET.'/transfer?address=0x00000000000000000000000000000000000000aa&uint256='.$units,
            PaymentPresenter::uri($p, 4));

        // On staging the QR points at Circle's Sepolia USDC, never at the mainnet contract.
        config(['chains.network' => 'testnet']);
        $this->assertStringStartsWith('ethereum:'.self::SEPOLIA.'/transfer?', PaymentPresenter::uri($p, 4));
        $this->assertSame('https://sepolia.etherscan.io/tx/0xab', PaymentView::explorer('USDC', '0xab'));
        $this->assertSame('Sepolia', Chains::TESTNET_NAMES['USDC']);
    }

    public function test_addresses_and_rates(): void
    {
        $this->enableUsdc();
        $v = app(AddressValidator::class);
        $this->assertNull($v->error('USDC', '0x00000000000000000000000000000000000000aa'));
        $this->assertNotNull($v->error('USDC', 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4'));

        Http::fake([
            'api.coingecko.com/*' => Http::response(['usd-coin' => ['jpy' => 155.31], 'bitcoin' => ['jpy' => 15000000]]),
            '*' => Http::response([], 500),
        ]);
        app(RateService::class)->refresh();
        $this->assertSame(['coingecko'], app(RateService::class)->current('USDC')['sources']);
        $this->assertSame('155.3100000000', app(RateService::class)->fresh('USDC')->first()->rate_jpy);
    }

    public function test_checkout_shows_usdc_with_the_ethereum_only_warning(): void
    {
        $this->enableUsdc();
        $p = app(PaymentService::class)->create($this->merchant, ['amount_jpy' => 2000, 'currency' => 'USDC'], 'api');
        $this->get(route('pay.show', $p))->assertOk()
            ->assertSee('img/coins/usdc.png', false)
            ->assertSee('USDC は必ず Ethereum ネットワークで送ってください。');
    }
}
