<?php

namespace Tests\Feature\Payments;

use App\Models\Currency;
use App\Models\Payment;
use App\Services\Chain\BitcoinWatcher;
use App\Services\Chain\ChainWatcher;
use App\Services\Chain\EthereumWatcher;
use App\Services\Chain\Observed;
use App\Services\Chain\SolanaWatcher;
use App\Services\Chain\XrplWatcher;
use App\Services\Payments\PaymentMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Every currency in every payment mode: the payment asks the currency master's number of
 * confirmations, stays "detected" below it and is "confirmed" once the transfer reaches it.
 * The chains are replaced by one fake that reports the exact amount at a chosen depth.
 */
class PaymentModeMatrixTest extends TestCase
{
    use PaymentFixtures;
    use RefreshDatabase;

    private int $depth = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMerchant();
        $fake = new class($this) implements ChainWatcher
        {
            public function __construct(private PaymentModeMatrixTest $test) {}

            public function incoming(Payment $payment): array
            {
                return [new Observed('tx-'.$payment->public_id, (string) $payment->crypto_amount, 'sender', 1, $this->test->depth(), now())];
            }

            public function allIncoming(string $currency, string $address, Carbon $since): array
            {
                return [];
            }
        };
        foreach ([BitcoinWatcher::class, EthereumWatcher::class, SolanaWatcher::class, XrplWatcher::class] as $class) {
            $this->app->instance($class, $fake);
        }
    }

    public function depth(): int
    {
        return $this->depth;
    }

    private function check(Payment $p): Payment
    {
        return app(PaymentMonitor::class)->check($p->fresh(), 'test');
    }

    public function test_each_currency_confirms_at_its_mode_threshold(): void
    {
        $seen = [];
        foreach (['speed', 'normal', 'security'] as $mode) {
            $this->merchant->forceFill(['payment_mode' => $mode])->save();
            foreach (['BTC', 'ETH', 'SOL', 'XRP', 'JPYC'] as $code) {
                $need = Currency::where('code', $code)->first()->requiredConfirmations($mode);
                $p = $this->pay(['amount_jpy' => 3000, 'currency' => $code]);
                $this->assertSame($need, $p->required_confirmations, "{$code} {$mode}: required confirmations");

                if ($need > 0) {
                    $this->depth = $need - 1;
                    $this->assertSame('detected', $this->check($p)->status, "{$code} {$mode}: below the threshold");
                }
                $this->depth = $need;
                $p = $this->check($p);
                $this->assertSame('confirmed', $p->status, "{$code} {$mode}: at the threshold");
                $this->assertNotNull($p->confirmed_at);
                $seen[] = "{$code}/{$mode}={$need}";
            }
        }
        // The master as seeded: BTC 0/1/6, ETH 0/1/12, SOL 0/1/32, XRP 1/1/1, JPYC 0/1/12.
        $this->assertSame([
            'BTC/speed=0', 'ETH/speed=0', 'SOL/speed=0', 'XRP/speed=1', 'JPYC/speed=0',
            'BTC/normal=1', 'ETH/normal=1', 'SOL/normal=1', 'XRP/normal=1', 'JPYC/normal=1',
            'BTC/security=6', 'ETH/security=12', 'SOL/security=32', 'XRP/security=1', 'JPYC/security=12',
        ], $seen);
    }
}
