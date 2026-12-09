<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\CashbackTier;
use App\Models\FeeRate;
use App\Models\PaymentAlert;
use App\Models\ProductPrice;
use App\Models\RateSnapshot;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Services\Billing\Cashbacks;
use App\Services\Payments\Alerts;
use App\Services\Rates\RateService;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RatesAndMastersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
    }

    private function admin(string $role = 'admin'): AdminUser
    {
        return AdminUser::create(['name' => $role, 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    private function snap(string $c, string $source, string $rate): void
    {
        RateSnapshot::insert(['currency' => $c, 'source' => $source, 'rate_jpy' => $rate, 'fetched_at' => now()]);
    }

    public function test_sources_that_disagree_stop_the_currency_and_raise_an_alert(): void
    {
        $rates = app(RateService::class);
        $this->snap('BTC', 'coingecko', '15000000');
        $this->snap('BTC', 'bitflyer', '15200000');                 // 1.33%
        $this->assertSame('15100000.0000000000', $rates->current('BTC')['rate']);
        $this->snap('XRP', 'coingecko', '300');
        $this->snap('XRP', 'bitflyer', '310');                      // 3.33% > 2%
        $this->assertNull($rates->current('XRP'));
        $this->assertSame('3.33', RateService::spreadPercent($rates->fresh('XRP')));

        $rates->checkSpreads(app(Alerts::class));
        $rates->checkSpreads(app(Alerts::class));
        $this->assertSame(1, PaymentAlert::open()->where('type', 'rate_spread')->where('currency', 'XRP')->count());
        Setting::updateOrCreate(['key' => 'rate_max_spread_percent'], ['value' => '5']);
        $this->assertNotNull($rates->current('XRP'));
        $rates->checkSpreads(app(Alerts::class));
        $this->assertSame(0, PaymentAlert::open()->where('type', 'rate_spread')->count());

        $this->actingAs($this->admin('viewer'), 'admin')->get('/admin/rates')->assertOk()->assertSee('¥15,100,000')->assertSee('3.33%')->assertDontSee('name="rate_markup_percent"', false);
    }

    public function test_markup_and_spread_settings_are_admin_only(): void
    {
        $this->actingAs($this->admin('accounting'), 'admin')->put('/admin/rates', ['rate_markup_percent' => '1', 'rate_max_spread_percent' => '2'])->assertForbidden();
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->put('/admin/rates', ['rate_markup_percent' => '11', 'rate_max_spread_percent' => '2'])->assertSessionHasErrors('rate_markup_percent');
        $this->actingAs($admin, 'admin')->put('/admin/rates', ['rate_markup_percent' => '1.5', 'rate_max_spread_percent' => '3'])->assertSessionHas('status');
        $this->assertSame(['1.5', '3'], [Setting::get('rate_markup_percent'), Setting::get('rate_max_spread_percent')]);
        $this->assertTrue(AuditLog::where('action', 'settings.rates')->exists());
    }

    public function test_master_values_are_added_for_future_dates_only(): void
    {
        $this->actingAs($this->admin('reviewer'), 'admin')->post('/admin/masters/fee', ['effective_from' => today()->addDay()->toDateString(), 'percent' => '5'])->assertForbidden();
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->get('/admin/masters')->assertOk()->assertSee('6.5%')->assertSee('適用中');
        $this->actingAs($admin, 'admin')->post('/admin/masters/fee', ['effective_from' => today()->toDateString(), 'percent' => '5'])->assertSessionHasErrors('effective_from', null, 'fee');
        $from = today()->addMonth()->startOfMonth()->toDateString();
        $this->actingAs($admin, 'admin')->post('/admin/masters/fee', ['effective_from' => $from, 'percent' => '5.25'])->assertRedirect('/admin/masters');
        $this->assertSame('0.065000', (string) FeeRate::inForce()->rate);
        $this->assertSame('0.052500', (string) FeeRate::inForce($from)->rate);
        $this->actingAs($admin, 'admin')->post('/admin/masters/fee', ['effective_from' => $from, 'percent' => '5'])->assertRedirect();   // same date: replaced
        $this->assertSame('0.050000', (string) FeeRate::inForce($from)->rate);
        $this->assertSame(2, FeeRate::count());

        $this->actingAs($admin, 'admin')->post('/admin/masters/tax', ['effective_from' => $from, 'percent' => '8'])->assertRedirect();
        $this->assertSame('0.0800', (string) TaxRate::inForce($from)->rate);
        $this->actingAs($admin, 'admin')->post('/admin/masters/price', ['effective_from' => $from, 'item' => 'shipping', 'amount' => '1500', 'tax_percent' => '10'])->assertRedirect();
        $this->assertSame(1650, ProductPrice::for('shipping', $from)->amountInclTax());

        $current = FeeRate::inForce();
        $this->actingAs($admin, 'admin')->delete("/admin/masters/fee/{$current->id}")->assertStatus(409);
        $future = FeeRate::inForce($from);
        $this->actingAs($admin, 'admin')->delete("/admin/masters/fee/{$future->id}")->assertRedirect();
        $this->assertSame(1, FeeRate::count());
    }

    public function test_cashback_tiers_and_minimum_payout_are_editable(): void
    {
        $admin = $this->admin();
        $next = today()->addMonthNoOverflow()->startOfMonth();
        $this->actingAs($this->admin('reviewer'), 'admin')->post('/admin/masters/cashback', ['effective_from' => $next->toDateString(), 'tiers' => [['nth' => 1, 'percent' => '1']]])->assertForbidden();
        $this->actingAs($admin, 'admin')->get('/admin/masters')->assertOk()->assertSee('5回目以降：0.5%', false);

        $this->actingAs($admin, 'admin')->post('/admin/masters/cashback', ['effective_from' => $next->copy()->addDays(1)->toDateString(), 'tiers' => [['nth' => 1, 'percent' => '1']]])
            ->assertSessionHasErrors('effective_from', null, 'cashback');
        $this->actingAs($admin, 'admin')->post('/admin/masters/cashback', ['effective_from' => $next->toDateString(), 'tiers' => [['nth' => 2, 'percent' => '1']]])
            ->assertSessionHasErrors('tiers', null, 'cashback');
        $this->actingAs($admin, 'admin')->post('/admin/masters/cashback', ['effective_from' => $next->toDateString(),
            'tiers' => [['nth' => 3, 'percent' => '0.3'], ['nth' => 1, 'percent' => '0.15'], ['nth' => '', 'percent' => '']]])->assertRedirect('/admin/masters');
        $this->assertSame('0.001000', CashbackTier::rateFor(1));
        $this->assertSame('0.001500', CashbackTier::rateFor(2, $next));
        $this->assertSame('0.003000', CashbackTier::rateFor(9, $next));
        $this->actingAs($admin, 'admin')->post('/admin/masters/cashback', ['effective_from' => $next->toDateString(), 'tiers' => [['nth' => 1, 'percent' => '0.2']]])->assertRedirect();
        $this->assertSame(1, CashbackTier::whereDate('effective_from', $next)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'master.cashback_saved']);

        $now = CashbackTier::whereDate('effective_from', '<=', today())->max('effective_from');
        $this->actingAs($admin, 'admin')->delete('/admin/masters/cashback/'.substr($now, 0, 10))->assertStatus(409);
        $this->actingAs($admin, 'admin')->delete('/admin/masters/cashback/'.$next->toDateString())->assertRedirect();
        $this->assertSame(0, CashbackTier::whereDate('effective_from', $next)->count());

        $this->actingAs($admin, 'admin')->put('/admin/masters/cashback-min-payout', ['min_payout' => '-1'])->assertSessionHasErrors('min_payout', null, 'minpay');
        $this->actingAs($admin, 'admin')->put('/admin/masters/cashback-min-payout', ['min_payout' => '1000'])->assertRedirect('/admin/masters');
        $this->assertSame(1000, Cashbacks::minPayout());
        $this->assertDatabaseHas('audit_logs', ['action' => 'master.cashback_min_payout_saved']);
    }
}
