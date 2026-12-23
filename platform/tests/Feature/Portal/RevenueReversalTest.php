<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\AgentRank;
use App\Models\BusinessCardOrder;
use App\Models\TerminalOrder;
use App\Services\Billing\Journal;
use App\Services\Billing\Revenue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/**
 * 収益管理 and 仕訳CSV: business card sales count, and a cancellation never rewrites a past month — it is a 取消
 * in the month it happened (accrual), and the refund of paid money is booked when it is paid back (cash, journal).
 */
class RevenueReversalTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private Agent $agent;

    private function card(string $number, int $total, int $qty, array $over = []): BusinessCardOrder
    {
        return BusinessCardOrder::create($over + ['number' => $number, 'agent_id' => $this->agent->id, 'quantity' => $qty, 'unit_price_jpy' => 1100,
            'subtotal_jpy' => 0, 'shipping_jpy' => 0, 'total_jpy' => $total, 'tax_jpy' => 0, 'card' => [], 'ship_to' => [], 'payee' => [], 'due_on' => today()->addDays(7)]);
    }

    private function figures(string $period, string $basis = 'accrual'): array
    {
        $r = app(Revenue::class)->forMonth($period, $basis);
        $line = collect($r['sales'])->keyBy('key');

        return ['sales_total' => $r['sales_total'], 'costs_total' => $r['costs_total'],
            'lines' => $line->map(fn ($s) => [$s['billed'], $s['canceled']])->all()];
    }

    public function test_cancellations_are_reversals_in_their_own_month(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00'));
        $this->setUpMerchant();
        $this->agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::firstOrFail()->id, 'business_type' => 'corp', 'company' => 'リンク',
            'representative' => 'x', 'email' => 'a@example.com', 'phone' => '03-0000-0000']);
        $join = AgentJoinFee::create(['number' => 'JF-0001', 'agent_id' => $this->agent->id, 'rank' => ['code' => 'L1', 'name' => 'x'], 'amount_jpy' => 110000,
            'tax_rate' => '0.1', 'tax_jpy' => 10000, 'issuer' => [], 'issued_on' => '2026-12-01', 'due_on' => '2026-12-15']);
        $this->travelTo(Carbon::parse('2026-12-05 09:00:00'));
        $order = TerminalOrder::create(['number' => 'O-0001', 'agent_id' => $this->agent->id, 'quantity' => 2, 'lines' => [], 'taxes' => [], 'subtotal_jpy' => 120000,
            'tax_jpy' => 12000, 'total_jpy' => 132000, 'ship_to' => [], 'issuer' => [], 'issued_on' => '2026-12-05', 'due_on' => '2026-12-12']);
        $order->update(['status' => 'paid', 'paid_on' => '2026-12-08']);
        $this->travelTo(Carbon::parse('2026-12-10 11:00:00'));
        // ordered and canceled the same day: the charge and its 取消 both stay in December
        $this->card('BC-0001', 4880, 4)->update(['status' => 'canceled', 'canceled_at' => now(), 'cancel_reason' => '代理店によるキャンセル']);
        $this->travelTo(Carbon::parse('2026-12-12 11:00:00'));
        $this->card('BC-0002', 1340, 1, ['status' => 'paid', 'paid_on' => '2026-12-13']);
        $unit = app(Revenue::class)->unitCost($order);
        $this->assertGreaterThan(0, $unit);

        $this->travelTo(Carbon::parse('2027-01-02 09:00:00'));
        $dec = $this->figures('2026-12');
        $decCash = $this->figures('2026-12', 'cash');
        $decJournal = app(Journal::class)->forMonth('2026-12');
        $this->assertSame([132000, 0], $dec['lines']['terminal']);
        $this->assertSame([6220, 4880], $dec['lines']['card']);
        $this->assertSame([110000, 0], $dec['lines']['join']);
        $this->assertSame(132000 + 6220 + 110000 - 4880, $dec['sales_total']);
        $this->assertSame([132000 + 1340, $unit], [$decCash['sales_total'], $decCash['costs_total']]);
        $csv = implode("\n", array_map(fn ($r) => implode(',', $r), $decJournal));
        $this->assertStringContainsString('2026-12-10,BC-0001,売掛金,,4880,売上高,名刺販売,4880', $csv);
        $this->assertStringContainsString('2026-12-10,BC-0001,売上高,名刺販売,4880,売掛金,,4880', $csv);
        $this->assertStringContainsString('2026-12-13,BC-0002,普通預金,,1340,売掛金,,1340', $csv);
        $this->assertStringContainsString('2026-12-08,O-0001,普通預金,,132000,売掛金,,132000', $csv);

        // January: the paid terminal order is canceled (要返金) and the join fee voided
        $this->travelTo(Carbon::parse('2027-01-05 10:00:00'));
        $join->update(['status' => 'void', 'voided_at' => now()]);
        $this->travelTo(Carbon::parse('2027-01-10 10:00:00'));
        $order->update(['status' => 'canceled', 'canceled_at' => now(), 'refund_status' => 'pending', 'refund_amount_jpy' => 132000]);
        // February: the refund is paid back
        $this->travelTo(Carbon::parse('2027-02-03 10:00:00'));
        $order->update(['refund_status' => 'refunded', 'refunded_on' => '2027-02-03']);
        $this->travelTo(Carbon::parse('2027-03-01 10:00:00'));

        // December (exported earlier) is unchanged, on both bases and in the journal
        $this->assertSame($dec, $this->figures('2026-12'));
        $this->assertSame($decCash, $this->figures('2026-12', 'cash'));
        $this->assertSame($decJournal, app(Journal::class)->forMonth('2026-12'));

        // January: the 取消 lines (accrual); nothing moved in cash until the refund
        $jan = $this->figures('2027-01');
        $this->assertSame([[0, 132000], [0, 110000]], [$jan['lines']['terminal'], $jan['lines']['join']]);
        $this->assertSame([-242000, -$unit], [$jan['sales_total'], $jan['costs_total']]);
        $this->assertSame(0, $this->figures('2027-01', 'cash')['sales_total']);
        $janJournal = implode("\n", array_map(fn ($r) => implode(',', $r), app(Journal::class)->forMonth('2027-01')));
        $this->assertStringContainsString('2027-01-10,O-0001,売上高,端末販売,132000,売掛金,,132000', $janJournal);
        $this->assertStringContainsString("2027-01-10,O-0001,商品,端末,{$unit},売上原価,,{$unit}", $janJournal);
        $this->assertStringContainsString('2027-01-05,JF-0001,売上高,代理店加盟金,110000,売掛金,,110000', $janJournal);

        // February: the refund (cash basis 取消, journal receivable against bank)
        $feb = $this->figures('2027-02', 'cash');
        $this->assertSame([[0, 132000], -132000, -$unit], [$feb['lines']['terminal'], $feb['sales_total'], $feb['costs_total']]);
        $this->assertSame(0, $this->figures('2027-02')['sales_total']);
        $febJournal = implode("\n", array_map(fn ($r) => implode(',', $r), app(Journal::class)->forMonth('2027-02')));
        $this->assertStringContainsString('2027-02-03,O-0001,売掛金,,132000,普通預金,,132000', $febJournal);

        // the screens
        $admin = AdminUser::create(['name' => 'k', 'email' => 'k@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
        $this->actingAs($admin, 'admin')->get('/admin/revenue?period=2026-12')->assertOk()->assertSee('名刺販売（代理店）')->assertSee('取消')->assertSee('−¥4,880')
            ->assertSee('A-001');
        $this->actingAs($admin, 'admin')->get('/admin/revenue?period=2027-01')->assertOk()->assertSee('−¥242,000')->assertSee('−¥132,000');
        $this->actingAs($admin, 'admin')->get('/admin/revenue?period=2027-02&basis=cash')->assertOk()->assertSee('返金（取消）')->assertSee('−¥132,000');
        $csv = $this->actingAs($admin, 'admin')->get('/admin/revenue/csv?period=2026-12')->streamedContent();
        $this->assertStringContainsString('取消（この月）', $csv);
        $this->assertStringContainsString('名刺販売（代理店）,5個,6220,1340,0,-4880,1340', $csv);
        $agents = app(Revenue::class)->byAgent(app(Revenue::class)->forMonth('2027-01')['docs']);
        $this->assertSame(-242000, $agents->first()['sales']);
    }
}
