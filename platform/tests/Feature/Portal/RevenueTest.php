<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentSettlement;
use App\Models\FeeInvoice;
use App\Models\MerchantCashback;
use App\Models\MonthClose;
use App\Models\TerminalOrder;
use App\Services\Billing\Revenue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class RevenueTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    public function test_a_month_sums_issued_documents(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 09:00:00'));
        $this->setUpMerchant();
        $agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::firstOrFail()->id, 'business_type' => 'corp', 'company' => 'x',
            'representative' => 'x', 'email' => 'a@example.com', 'phone' => '03-0000-0000']);
        $close = MonthClose::create(['period' => '2026-12', 'status' => 'confirmed', 'rates' => [], 'rates_fetched_at' => now()]);
        $inv = fn ($n, $total, $status) => FeeInvoice::create(['number' => $n, 'merchant_id' => $this->merchant->id, 'month_close_id' => $close->id, 'period' => '2026-12',
            'lines' => [], 'issuer' => [], 'subtotal_jpy' => 0, 'tax_rate' => '0.1', 'tax_jpy' => 0, 'total_jpy' => $total, 'issued_on' => '2027-01-01', 'due_on' => '2027-01-31', 'status' => $status]);
        $inv('INV-2612-0001', 11000, 'paid');
        TerminalOrder::create(['number' => 'O-0001', 'agent_id' => $agent->id, 'quantity' => 2, 'lines' => [], 'taxes' => [], 'subtotal_jpy' => 120000, 'tax_jpy' => 12000,
            'total_jpy' => 132000, 'ship_to' => [], 'issuer' => [], 'issued_on' => '2026-12-05', 'due_on' => '2026-12-20', 'status' => 'unpaid']);
        AgentSettlement::create(['number' => 'PN-2612-0001', 'agent_id' => $agent->id, 'period' => '2026-12', 'rank' => [], 'terminal_amount' => 0, 'continuing_amount' => 1000,
            'referral_amount' => 0, 'monthly_fee' => 3000, 'net' => -2000, 'kind' => 'invoice', 'details' => [], 'issuer' => [], 'issued_on' => '2027-01-02', 'due_on' => '2027-01-31', 'status' => 'unpaid']);
        MerchantCashback::create(['number' => 'CB-2612-0001', 'merchant_id' => $this->merchant->id, 'period' => '2026-12', 'payment_count' => 1, 'base_jpy' => 100000,
            'amount_jpy' => 100, 'total_jpy' => 100, 'status' => 'carried', 'details' => [], 'due_on' => '2027-01-31']);

        $r = app(Revenue::class)->forMonth('2026-12');
        // sales 11,000 + 132,000 + 3,000; unpaid: the order and the ¥2,000 not covered by rewards
        $this->assertSame([146000, 134000, 12000], [$r['sales_total'], $r['unpaid'], $r['collected']]);
        // costs: continuing 1,000 + cashback 100 + 2 × ¥33,000 unit cost
        $this->assertSame([67100, 78900], [$r['costs_total'], $r['gross']]);

        $admin = AdminUser::create(['name' => 'k', 'email' => 'k@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
        $this->actingAs($admin, 'admin')->get('/admin/revenue')->assertOk()->assertSee('2026年12月の売上')->assertSee('¥146,000');
        $csv = $this->actingAs($admin, 'admin')->get('/admin/revenue/csv?period=2026-12')->streamedContent();
        $this->assertStringContainsString('粗利,,78900', $csv);
        $this->actingAs($admin, 'admin')->get('/admin/revenue?period=2026-12')->assertOk()->assertSee('A-001')->assertSee('M-0001')->assertSee('¥11,000');

        // Cash basis: the fee invoice and the statement get paid in January, the order in December
        FeeInvoice::where('number', 'INV-2612-0001')->update(['paid_on' => '2027-01-05']);
        TerminalOrder::where('number', 'O-0001')->update(['status' => 'paid', 'paid_on' => '2026-12-15']);
        AgentSettlement::where('number', 'PN-2612-0001')->update(['status' => 'paid', 'paid_on' => '2027-01-20']);
        $dec = app(Revenue::class)->forMonth('2026-12', 'cash');
        $this->assertSame([132000, 132000, 66000], [$dec['sales_total'], $dec['collected'], $dec['costs_total']]);
        $jan = app(Revenue::class)->forMonth('2027-01', 'cash');
        // fee 11,000 + monthly fee 3,000; costs: the ¥1,000 reward (the cashback was carried, not paid)
        $this->assertSame([14000, 1000], [$jan['sales_total'], $jan['costs_total']]);
        $this->actingAs($admin, 'admin')->get('/admin/revenue?period=2026-12&basis=cash')->assertOk()->assertSee('入金ベース')->assertSee('¥132,000')->assertDontSee('請求済・未入金');

        $journal = $this->actingAs($admin, 'admin')->get('/admin/revenue/journal?period=2026-12')->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-12-31,INV-2612-0001,売掛金,,11000,売上高,プラットフォーム利用料,11000', $journal);
        $this->assertStringContainsString('2026-12-05,O-0001,売上原価,,66000,商品,端末,66000', $journal);
        $this->assertStringContainsString('2026-12-15,O-0001,普通預金,,132000,売掛金,,132000', $journal);
        $this->assertStringContainsString('2026-12-31,PN-2612-0001,未払金,,1000,売掛金,,1000', $journal);
        $this->assertStringNotContainsString('2027-01-05', $journal);
        $jan = $this->actingAs($admin, 'admin')->get('/admin/revenue/journal?period=2027-01')->streamedContent();
        $this->assertStringContainsString('2027-01-20,PN-2612-0001,普通預金,,2000,売掛金,,2000', $jan);

        $support = AdminUser::create(['name' => 's', 'email' => 's@example.com', 'password' => 'correct-horse-42', 'role' => 'reviewer']);
        $this->actingAs($support, 'admin')->get('/admin/revenue')->assertForbidden();
        $this->actingAs($support, 'admin')->get('/admin/revenue/journal')->assertForbidden();
    }
}
