<?php

namespace Tests\Feature;

use App\Mail\MerchantStatusMail;
use App\Models\AgentRank;
use App\Models\CashbackTier;
use App\Models\Currency;
use App\Models\FeeRate;
use App\Models\Merchant;
use App\Models\ProductPrice;
use App\Models\Setting;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
    }

    public function test_confirmations_per_mode_match_the_spec(): void
    {
        $btc = Currency::where('code', 'BTC')->first();
        $this->assertSame([0, 1, 6], [$btc->requiredConfirmations('speed'), $btc->requiredConfirmations('normal'), $btc->requiredConfirmations('security')]);
        $this->assertSame(1, Currency::where('code', 'XRP')->first()->requiredConfirmations('speed'));
        $this->assertSame(120, $btc->delay_alert_minutes);
    }

    public function test_effective_dated_fee_rate_keeps_past_values(): void
    {
        FeeRate::create(['rate' => '0.012000', 'effective_from' => '2027-04-01']);

        $this->assertNull(FeeRate::inForce('2026-11-30'));
        $this->assertSame('0.065000', (string) FeeRate::inForce('2027-03-31')->rate);
        $this->assertSame('0.012000', (string) FeeRate::inForce('2027-04-01')->rate);
    }

    public function test_terminal_prices_are_tax_inclusive_on_screen(): void
    {
        $price = ProductPrice::for('merchant_price', '2026-12-06');
        $this->assertSame(132000, $price->amountInclTax());
        $this->assertSame(33000, ProductPrice::for('unit_cost', '2026-12-06')->amountInclTax());
    }

    public function test_admin_can_change_unit_cost_from_a_date(): void
    {
        ProductPrice::create(['item' => 'unit_cost', 'amount_excl_tax' => 28000, 'tax_rate' => '0.1000', 'effective_from' => '2027-01-01']);

        $this->assertSame(30000, ProductPrice::for('unit_cost', '2026-12-31')->amount_excl_tax);
        $this->assertSame(28000, ProductPrice::for('unit_cost', '2027-01-01')->amount_excl_tax);
    }

    public function test_cashback_tier_by_nth_payment(): void
    {
        $this->assertSame('0.001000', CashbackTier::rateFor(1, '2026-12-06'));
        $this->assertSame('0.004000', CashbackTier::rateFor(4, '2026-12-06'));
        $this->assertSame('0.005000', CashbackTier::rateFor(37, '2026-12-06')); // 5th and later
    }

    public function test_agent_rank_terms(): void
    {
        $l2 = AgentRank::where('code', 'L2')->first()->termsOn('2026-12-06');
        $this->assertSame(398000, (int) $l2->join_fee);
        $this->assertSame(30000, (int) $l2->terminal_reward);
    }

    public function test_decided_business_rules_are_recorded(): void
    {
        $this->assertTrue(Setting::get('refunds_count_for_fee_and_cashback'));
        $this->assertSame(0, Setting::get('trusted_browser_days')['admin']);
        $this->assertSame(10000, Setting::get('cashback_min_payout'));
    }

    public function test_agent_wholesale_price_is_66000_including_tax(): void
    {
        $this->seed(MasterSeeder::class); // second run: the seeder must be re-runnable
        $p = ProductPrice::for('agent_wholesale', '2026-12-06');
        $this->assertSame(60000, (int) $p->amount_excl_tax);
        $this->assertSame(66000, $p->amountInclTax());
    }

    public function test_seeding_fills_only_empty_issuer_fields_with_the_operator(): void
    {
        $issuer = Setting::get('invoice_issuer');
        $this->assertSame(['株式会社GANECCI', '135-0091'], [$issuer['company'], $issuer['postal']]);
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => ['company' => '変更後', 'postal' => '', 'bank' => '銀行']]);
        $this->seed(MasterSeeder::class);
        $issuer = Setting::get('invoice_issuer');
        $this->assertSame(['変更後', '135-0091', '銀行'], [$issuer['company'], $issuer['postal'], $issuer['bank']]);
    }

    public function test_system_mails_carry_the_support_address_and_operator(): void
    {
        $html = (new MerchantStatusMail(Merchant::make(['store_name' => 'x', 'representative' => 'y', 'code' => 'M-0001']), true, 'r'))->render();
        $this->assertStringContainsString('support@minapay-crypto.com', $html);
        $this->assertStringContainsString('運営：株式会社GANECCI', $html);
    }

    public function test_the_seeded_issuer_name_is_changed_to_the_registered_form_but_an_edited_one_is_kept(): void
    {
        $migration = require database_path('migrations/2027_01_28_000100_operator_name_kabushiki_kaisha_first.php');
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => ['company' => 'GANECCI株式会社', 'postal' => '135-0091']]);
        $migration->up();
        $this->assertSame(['株式会社GANECCI', '135-0091'], [Setting::get('invoice_issuer')['company'], Setting::get('invoice_issuer')['postal']]);
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => ['company' => '別の会社']]);
        $migration->up();
        $this->assertSame('別の会社', Setting::get('invoice_issuer')['company']);
    }
}
