<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentRankTerm;
use App\Models\AgentUser;
use App\Models\Payment;
use App\Models\TerminalShipment;
use App\Services\Agents\Rewards;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class AgentRewardTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private Agent $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00'));
        $this->setUpMerchant();
        $rank = AgentRank::orderBy('sort')->firstOrFail();   // L1: ¥20,000 per terminal, 0.2%, ¥3,000 a month
        $this->agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => $rank->id, 'business_type' => 'corp', 'company' => '株式会社リンク',
            'representative' => 'x', 'email' => 'agent@example.com', 'phone' => '03-0000-0000']);
        $this->merchant->update(['agent_id' => $this->agent->id]);
    }

    private function completed(string $amount, string $rate, string $at, string $status = 'confirmed'): Payment
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $p->forceFill(['status' => $status, 'received_amount' => $amount, 'rate_jpy' => $rate, 'confirmed_at' => Carbon::parse($at)])->save();

        return $p;
    }

    private function shipped(int $qty, string $on, string $status = 'shipped'): void
    {
        TerminalShipment::create(['number' => TerminalShipment::nextNumber(), 'merchant_id' => $this->merchant->id, 'agent_id' => $this->agent->id,
            'quantity' => $qty, 'ship_to' => [], 'due_on' => $on, 'status' => $status, 'source' => 'admin', 'shipped_on' => $status === 'shipped' ? $on : null]);
    }

    public function test_rewards_of_a_month_follow_the_spec_formulas(): void
    {
        $this->shipped(2, '2026-12-03');
        $this->shipped(1, '2026-11-30');                      // previous month
        $this->shipped(5, '2026-12-05', 'requested');         // not shipped yet
        $this->completed('0.001', '15000000.5', '2026-12-01 00:10');    // ¥15,000 (truncated)
        $this->completed('0.002', '15000000', '2026-12-10 10:00', 'overpaid');   // ¥30,000
        $this->completed('9', '15000000', '2026-11-30 23:59');          // last month
        $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);        // waiting: not counted

        $r = app(Rewards::class)->forMonth($this->agent, '2026-12');
        $this->assertSame([2, 40000], [$r['terminal']['units'], $r['terminal']['amount']]);
        $this->assertSame([2, 45000, 90], [$r['continuing']['count'], $r['continuing']['yen'], $r['continuing']['amount']]);   // 45,000 × 0.2%
        $this->assertSame([3000, 40090, 37090], [$r['monthly_fee'], $r['total'], $r['net']]);

        // a rate change applies from its effective date only
        $t = AgentRankTerm::where('agent_rank_id', $this->agent->agent_rank_id)->firstOrFail();
        AgentRankTerm::create(array_merge($t->only(['agent_rank_id', 'join_fee', 'monthly_fee', 'terminal_reward', 'referral_rate']),
            ['continuing_rate' => '0.010000', 'effective_from' => '2026-12-05']));
        $r = app(Rewards::class)->forMonth($this->agent, '2026-12');
        $this->assertSame(30 + 300, $r['continuing']['amount']);     // ¥15,000 × 0.2% + ¥30,000 × 1%
        $this->assertCount(2, $r['continuing']['rows']);
    }

    public function test_agent_and_admin_screens(): void
    {
        $this->shipped(1, '2026-12-03');
        $this->completed('0.001', '15000000', '2026-12-01 10:00');
        $this->agent->forceFill(['created_at' => '2026-11-01 09:00'])->save();   // registered before November
        $user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => 'x', 'email' => 'agent@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($user, 'agent')->get('/agent/rewards')->assertOk()->assertSee('¥20,000')->assertSee('¥30')->assertSee('テスト店')->assertSee('見込み');
        $this->actingAs($user, 'agent')->get('/agent/rewards?period=2026-11')->assertOk()->assertSee('この月に出荷登録した端末はありません');

        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
        $this->actingAs($admin, 'admin')->get('/admin/agent-rewards')->assertOk()->assertSee('A-001')->assertSee('¥17,030');   // 20,000 + 30 − 3,000
        $this->actingAs($admin, 'admin')->get("/admin/agent-rewards/{$this->agent->id}?period=2026-12")->assertOk()->assertSee('テスト店');
        $support = AdminUser::create(['name' => 's', 'email' => 's@example.com', 'password' => 'correct-horse-42', 'role' => 'support']);
        $this->actingAs($support, 'admin')->get('/admin/agent-rewards')->assertForbidden();
    }
}
