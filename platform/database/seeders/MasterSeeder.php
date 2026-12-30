<?php

namespace Database\Seeders;

use App\Models\AgentRank;
use App\Models\CashbackTier;
use App\Models\Currency;
use App\Models\FeeRate;
use App\Models\ProductPrice;
use App\Models\Setting;
use App\Models\TaxRate;
use Illuminate\Database\Seeder;

/**
 * Initial master values agreed with the owner (2026-12). All of them can be
 * changed later from the admin portal with a new effective date.
 */
class MasterSeeder extends Seeder
{
    private const FROM = '2026-12-01';

    public function run(): void
    {
        // Required confirmations per payment mode, and the delay-alert threshold.
        $currencies = [
            ['BTC', 'Bitcoin', 'bitcoin', 8, null, [0, 1, 6], 120],
            ['ETH', 'Ethereum', 'ethereum', 6, null, [0, 1, 12], 30],
            ['SOL', 'Solana', 'solana', 4, null, [0, 1, 32], 30],
            ['XRP', 'XRP', 'xrpl', 4, null, [1, 1, 1], 30],
            // JPYC issued by JPYC Inc. as an electronic payment instrument (資金移動業), Ethereum mainnet.
            // Source: github.com/jpycoin (official). Not the old prepaid JPYC.
            ['JPYC', 'JPYC', 'ethereum', 2, '0xE7C3D8C9a439feDe00D2600032D5dB0Be71C3c29', [0, 1, 12], 30],
            // USDC issued by Circle, Ethereum mainnet (6 decimals on chain; 4 shown, so the amount tail
            // stays under about 0.01 USDC). Source: github.com/circlefin (official).
            ['USDC', 'USD Coin', 'ethereum', 4, '0xA0b86991c6218b36c1d19D4a2e9Eb0cE3606eB48', [0, 1, 12], 30],
            // USDT issued by Tether, TRC-20 on TRON mainnet (6 decimals on chain; 4 shown). Solidified
            // transfers are final, so 1 confirmation is the most there is. For merchants outside Japan:
            // offered only where the operator allows it merchant by merchant (restricted), never on public pages.
            ['USDT', 'Tether USD (TRC-20)', 'tron', 4, 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t', [0, 1, 1], 30],
        ];
        foreach ($currencies as $i => [$code, $name, $network, $dec, $contract, [$speed, $normal, $security], $alert]) {
            Currency::updateOrCreate(['code' => $code], [
                'name' => $name, 'network' => $network, 'decimals' => $dec, 'contract_address' => $contract,
                'confirmations' => compact('speed', 'normal', 'security'), 'delay_alert_minutes' => $alert, 'sort' => $i,
            ] + ($code === 'USDC' ? ['enabled' => (bool) config('chains.usdc_enabled')] : [])
              + ($code === 'USDT' ? ['restricted' => true] : []));
        }

        FeeRate::updateOrCreate(['effective_from' => self::FROM], ['rate' => '0.065000']);   // 6.5%, tax-exclusive (owner, 2026-12)
        TaxRate::updateOrCreate(['effective_from' => self::FROM], ['rate' => '0.1000']);

        $ranks = [
            ['L1', 'ベーシック', 0, 3000, 20000, '0.002', '0.05'],
            ['L2', 'スタンダード', 398000, 10000, 30000, '0.004', '0.06'],
            ['L3', 'プレミアム', 980000, 30000, 40000, '0.006', '0.07'],
            ['L4', 'エグゼクティブ', 5000000, 50000, 50000, '0.008', '0.08'],
            ['L5', 'マスター', 10000000, 0, 60000, '0.010', '0.10'],
        ];
        foreach ($ranks as $i => [$code, $name, $join, $monthly, $terminal, $cont, $ref]) {
            // L1 is for existing agents only: no new applications (agent terms).
            $rank = AgentRank::updateOrCreate(['code' => $code], ['name' => $name, 'sort' => $i + 1, 'accepts_applications' => $code !== 'L1']);
            $rank->terms()->updateOrCreate(['effective_from' => self::FROM], [
                'join_fee' => $join, 'monthly_fee' => $monthly, 'terminal_reward' => $terminal,
                'continuing_rate' => $cont, 'referral_rate' => $ref,
            ]);
        }

        foreach ([1 => '0.001', 2 => '0.002', 3 => '0.003', 4 => '0.004', 5 => '0.005'] as $nth => $rate) {
            CashbackTier::updateOrCreate(['nth' => $nth, 'effective_from' => self::FROM], ['rate' => $rate]);
        }

        // Terminal prices, stored tax-exclusive. Owner's figures (tax-inclusive): merchant ¥132,000, agent wholesale ¥66,000.
        ProductPrice::updateOrCreate(['item' => 'merchant_price', 'effective_from' => self::FROM], ['amount_excl_tax' => 120000, 'tax_rate' => '0.1000']);
        ProductPrice::updateOrCreate(['item' => 'agent_wholesale', 'effective_from' => self::FROM], ['amount_excl_tax' => 60000, 'tax_rate' => '0.1000']);
        ProductPrice::updateOrCreate(['item' => 'unit_cost', 'effective_from' => self::FROM], ['amount_excl_tax' => 30000, 'tax_rate' => '0.1000']);
        ProductPrice::updateOrCreate(['item' => 'shipping', 'effective_from' => self::FROM], ['amount_excl_tax' => 2000, 'tax_rate' => '0.1000']);   // ¥2,200 incl. tax per delivery, nationwide (owner, 2026-12)

        // オンラインのみ plan (API included), owner 2026-12-23: initial fee ¥43,780 and monthly fee ¥11,000, tax-inclusive.
        // Initial values only (firstOrCreate): a value edited in the admin portal is kept by later deploys.
        ProductPrice::firstOrCreate(['item' => 'online_initial_fee', 'effective_from' => self::FROM], ['amount_excl_tax' => 39800, 'tax_rate' => '0.1000']);
        ProductPrice::firstOrCreate(['item' => 'online_monthly_fee', 'effective_from' => self::FROM], ['amount_excl_tax' => 10000, 'tax_rate' => '0.1000']);

        // Initial values only: the admin portal can change them, and a deploy must not undo that.
        Setting::firstOrCreate(['key' => 'cashback_min_payout'], ['value' => 10000]);
        Setting::firstOrCreate(['key' => 'refunds_count_for_fee_and_cashback'], ['value' => true]);
        // Invoice issuer: fill only the fields still empty with the operator's published details
        // and receiving account (the registration number is entered by the owner on the admin screen).
        $issuer = (array) Setting::get('invoice_issuer', []);
        foreach (['company' => config('operator.name'), 'postal' => config('operator.postal'), 'address' => config('operator.address'),
            'bank' => config('operator.receiving_account.text')] as $k => $v) {
            if (trim((string) ($issuer[$k] ?? '')) === '') {
                $issuer[$k] = $v;
            }
        }
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => $issuer]);
        Setting::updateOrCreate(['key' => 'trusted_browser_days'], ['value' => ['merchant' => 30, 'agent' => 30, 'admin' => 0]]);
    }
}
