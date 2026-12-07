<?php

namespace Tests\Feature\Payments;

use App\Models\FeeRate;
use App\Models\Merchant;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\RateSnapshot;
use App\Services\Payments\PaymentService;
use Database\Seeders\MasterSeeder;

trait PaymentFixtures
{
    private Merchant $merchant;

    private function setUpMerchant(): void
    {
        $this->seed(MasterSeeder::class);
        // Fixtures compute fees at a round 1% to keep the expected figures readable.
        FeeRate::query()->update(['rate' => '0.010000']);
        $this->merchant = Merchant::create([
            'code' => 'M-0001', 'business_type' => 'corp', 'company' => '株式会社テスト', 'store_name' => 'テスト店',
            'industry' => 'retail', 'usage' => 'terminal', 'representative' => '山田', 'email' => 'shop@example.com',
            'phone' => '03-0000-0000', 'enabled_currencies' => ['BTC', 'ETH', 'SOL', 'XRP', 'JPYC'],
        ]);
        foreach (['BTC' => 'bc1qtest', 'ETH' => '0xabc', 'SOL' => 'SoLaddr', 'XRP' => 'rXRPaddr', 'JPYC' => '0xabc'] as $c => $a) {
            MerchantWallet::create(['merchant_id' => $this->merchant->id, 'currency' => $c, 'address' => $a]);
        }
        foreach (['BTC' => '15000000', 'ETH' => '500000', 'SOL' => '20000', 'XRP' => '300'] as $c => $r) {
            $this->rate($c, $r);
        }
    }

    private function rate(string $currency, string $rate, string $source = 'coingecko', int $ageSeconds = 0): void
    {
        RateSnapshot::create(['currency' => $currency, 'source' => $source, 'rate_jpy' => $rate, 'fetched_at' => now()->subSeconds($ageSeconds)]);
    }

    private function pay(array $input): Payment
    {
        return app(PaymentService::class)->create($this->merchant, $input, 'terminal');
    }
}
