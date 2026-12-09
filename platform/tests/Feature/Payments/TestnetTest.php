<?php

namespace Tests\Feature\Payments;

use App\Services\Wallets\AddressValidator;
use App\Support\Chains;
use App\Support\PaymentView;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestnetTest extends TestCase
{
    use RefreshDatabase;

    public function test_mainnet_by_default(): void
    {
        $this->seed(MasterSeeder::class);
        $this->assertFalse(Chains::testnet());
        $this->assertSame('https://etherscan.io/tx/0xab', PaymentView::explorer('ETH', '0xab'));
        $this->assertSame('0xE7C3D8C9a439feDe00D2600032D5dB0Be71C3c29', Chains::contract('JPYC'));
        $v = app(AddressValidator::class);
        $this->assertNull($v->error('BTC', 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4'));
        $this->assertNotNull($v->error('BTC', 'tb1qw508d6qejxtdg4y5r3zarvary0c5xw7kxpjzsx'));
    }

    public function test_testnet_switches_explorers_addresses_and_tokens(): void
    {
        $this->seed(MasterSeeder::class);
        config(['chains.network' => 'testnet', 'chains.ethereum.testnet_contracts.JPYC' => null]);
        $this->assertTrue(Chains::testnet());
        $this->assertSame('https://sepolia.etherscan.io/tx/0xab', PaymentView::explorer('JPYC', '0xab'));
        $this->assertSame('https://solscan.io/tx/5x?cluster=devnet', PaymentView::explorer('SOL', '5x'));
        $this->assertSame('https://mempool.space/testnet4/tx/ff', PaymentView::explorer('BTC', 'ff'));
        $this->assertNull(Chains::contract('JPYC'));   // the mainnet token is never watched on a test network
        config(['chains.ethereum.testnet_contracts.JPYC' => '0x1111111111111111111111111111111111111111']);
        $this->assertSame('0x1111111111111111111111111111111111111111', Chains::contract('JPYC'));

        $v = app(AddressValidator::class);
        $this->assertNull($v->error('BTC', 'tb1qw508d6qejxtdg4y5r3zarvary0c5xw7kxpjzsx'));          // BIP-173 test vector
        $this->assertNotNull($v->error('BTC', 'tb1qw508d6qejxtdg4y5r3zarvary0c5xw7kxpjzsy'));       // checksum
        $this->assertStringContainsString('テストネット', $v->error('BTC', 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4'));
        $this->assertNull($v->error('ETH', '0x52908400098527886E0F7030069857D2E4169EE7'));          // same format on Sepolia
    }

    public function test_production_never_uses_a_test_network(): void
    {
        $load = function (array $env) {
            $saved = [];
            foreach ($env as $k => $v) {
                $saved[$k] = [getenv($k), $_ENV[$k] ?? null, $_SERVER[$k] ?? null];
                putenv("{$k}={$v}");
                $_ENV[$k] = $_SERVER[$k] = $v;
            }
            $c = require config_path('chains.php');
            // Put the test process's own values back (APP_ENV=testing above all).
            foreach ($saved as $k => [$g, $e, $s]) {
                $g === false ? putenv($k) : putenv("{$k}={$g}");
                if ($e === null) {
                    unset($_ENV[$k]);
                } else {
                    $_ENV[$k] = $e;
                }
                if ($s === null) {
                    unset($_SERVER[$k]);
                } else {
                    $_SERVER[$k] = $s;
                }
            }

            return $c;
        };
        $prod = $load(['APP_ENV' => 'production', 'CHAIN_NETWORK' => 'testnet']);
        $this->assertSame(['mainnet', 'https://mempool.space/api'], [$prod['network'], $prod['bitcoin']['base_url']]);
        $stg = $load(['APP_ENV' => 'staging', 'CHAIN_NETWORK' => 'testnet', 'ALCHEMY_API_KEY' => 'k']);
        $this->assertSame('testnet', $stg['network']);
        $this->assertSame('https://eth-sepolia.g.alchemy.com/v2/k', $stg['ethereum']['url']);
        $this->assertSame('https://api.devnet.solana.com', $stg['solana']['url']);
        $this->assertSame(['https://s.altnet.rippletest.net:51234'], array_values($stg['xrpl']['urls']));
    }
}
