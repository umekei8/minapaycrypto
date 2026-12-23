<?php

namespace Tests\Feature\Delivery;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\AgentRank;
use App\Models\AgentRankTerm;
use App\Models\AgentSettlement;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\TerminalShipment;
use App\Services\Agents\JoinFees;
use App\Services\Agents\Rewards;
use App\Services\Agents\Settlements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/** Agent rewards: per-merchant truncation, referral reward fixed at payment, negative net, monthly fee edges. */
class AgentRewardEdgeTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private Agent $agent;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);   // hermetic: no chain, rate or webhook calls
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00'));
        $this->setUpMerchant();
        Mail::fake();
        $this->agent = $this->makeAgent('A-001', 'L1');   // ¥20,000 / unit, 0.2 %, ¥3,000 a month, refers at 5 %
        $this->merchant->update(['agent_id' => $this->agent->id]);
        $this->admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => ['company' => '株式会社テスト運営', 'postal' => '100-0001', 'address' => '東京都千代田区1-1',
            'registration_number' => 'T1234567890123', 'bank' => 'テスト銀行 本店 普通 1234567']]);
    }

    private function makeAgent(string $code, string $rank, array $extra = []): Agent
    {
        return Agent::create($extra + ['code' => $code, 'agent_rank_id' => AgentRank::where('code', $rank)->value('id'), 'business_type' => 'corp',
            'company' => '株式会社'.$code, 'representative' => 'x', 'email' => strtolower($code).'@example.com', 'phone' => '03-0000-0000']);
    }

    private function merchant(string $code, ?Agent $agent): Merchant
    {
        return Merchant::create(['code' => $code, 'business_type' => 'corp', 'company' => '会社'.$code, 'store_name' => '店'.$code, 'industry' => 'retail',
            'usage' => 'terminal', 'representative' => 'x', 'email' => strtolower($code).'@example.com', 'phone' => '03', 'enabled_currencies' => ['BTC'],
            'agent_id' => $agent?->id]);
    }

    private function completed(Merchant $m, string $received, string $rate, string $at): Payment
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $p->forceFill(['merchant_id' => $m->id, 'status' => 'confirmed', 'received_amount' => $received, 'rate_jpy' => $rate, 'confirmed_at' => Carbon::parse($at)])->save();

        return $p;
    }

    private function shipped(int $qty, ?string $on, string $status = 'shipped'): void
    {
        TerminalShipment::create(['number' => TerminalShipment::nextNumber(), 'merchant_id' => $this->merchant->id, 'agent_id' => $this->agent->id,
            'quantity' => $qty, 'ship_to' => [], 'due_on' => $on ?? '2026-12-01', 'status' => $status, 'source' => 'admin', 'shipped_on' => $on]);
    }

    /** 継続報酬は加盟店ごとに円換算を合計してから料率を掛け、加盟店ごとに1円未満を切り捨てる */
    public function test_continuing_reward_is_truncated_per_merchant(): void
    {
        $second = $this->merchant('M-0002', $this->agent);
        $this->completed($this->merchant, '0.00009993', '15000000', '2026-12-02 10:00');   // ¥1,498.95 → ¥1,498
        $this->completed($second, '0.00009993', '15000000', '2026-12-02 10:00');
        $r = app(Rewards::class)->forMonth($this->agent, '2026-12');
        $this->assertSame([1498, 1498], $r['continuing']['rows']->pluck('yen')->all());
        $this->assertSame([2, 2], $r['continuing']['rows']->pluck('amount')->all());   // 2.996 → 2, per merchant
        $this->assertSame(4, $r['continuing']['amount']);                              // not floor(5.992) = 5
    }

    /** 他の代理店の紹介加盟店・紹介元のない加盟店の決済は継続報酬に含まれない */
    public function test_other_agents_merchants_do_not_count(): void
    {
        $other = $this->makeAgent('A-002', 'L1');
        $this->completed($this->merchant('M-0002', $other), '1', '15000000', '2026-12-02 10:00');
        $this->completed($this->merchant('M-0003', null), '1', '15000000', '2026-12-02 10:00');
        $this->assertSame(0, app(Rewards::class)->forMonth($this->agent, '2026-12')['continuing']['amount']);
        $this->assertSame(30000, app(Rewards::class)->forMonth($other, '2026-12')['continuing']['amount']);
    }

    /** 端末販売報酬は出荷日が当月（1日〜末日）の「出荷済」のみ。出荷待ち・取消は対象外 */
    public function test_terminal_reward_counts_shipments_dated_in_the_month(): void
    {
        $this->shipped(1, '2026-12-01');
        $this->shipped(2, '2026-12-31');
        $this->shipped(4, '2027-01-01');
        $this->shipped(8, null, 'requested');
        $this->shipped(16, null, 'canceled');
        $r = app(Rewards::class)->forMonth($this->agent, '2026-12');
        $this->assertSame([3, 60000], [$r['terminal']['units'], $r['terminal']['amount']]);
    }

    /** 紹介報酬は加盟金の入金日時点の紹介元ランク料率で確定し、その後の料率変更の影響を受けない */
    public function test_referral_reward_is_fixed_at_the_payment_date(): void
    {
        $child = $this->makeAgent('A-002', 'L2', ['referrer_agent_id' => $this->agent->id, 'status' => 'awaiting_fee']);
        $fee = AgentJoinFee::create(['number' => 'JF-0001', 'agent_id' => $child->id, 'rank' => ['code' => 'L2', 'name' => 'x'], 'amount_jpy' => 398000,
            'tax_rate' => '0.1', 'tax_jpy' => 36181, 'issuer' => [], 'issued_on' => '2026-12-01', 'due_on' => '2026-12-15', 'referrer_agent_id' => $this->agent->id]);
        // L1's referral rate goes up from 2027-01-01; the fee is paid in December at 5 %
        $t = AgentRankTerm::where('agent_rank_id', $this->agent->agent_rank_id)->firstOrFail();
        AgentRankTerm::create(array_merge($t->only(['agent_rank_id', 'join_fee', 'monthly_fee', 'terminal_reward', 'continuing_rate']),
            ['referral_rate' => '0.200000', 'effective_from' => '2027-01-01']));
        app(JoinFees::class)->markPaid($fee, '2026-12-31', null, $this->admin);
        $fee->refresh();
        $this->assertSame(['paid', 19900], [$fee->status, (int) $fee->referral_amount]);   // 398,000 × 5 %
        $this->assertSame('active', $child->fresh()->status);
        $this->assertSame(19900, app(Rewards::class)->forMonth($this->agent, '2026-12')['referral']['amount']);
        $this->assertSame(0, app(Rewards::class)->forMonth($this->agent, '2027-01')['referral']['amount']);   // counted in the month paid only
        // paying twice is refused and changes nothing
        $this->assertFalse(app(JoinFees::class)->markPaid($fee, '2027-01-02', null, $this->admin));
        $this->assertSame('2026-12-31', $fee->fresh()->paid_on->toDateString());
    }

    /** 紹介元のない加盟金は入金しても紹介報酬が発生しない */
    public function test_join_fee_without_a_referrer_earns_nothing(): void
    {
        $child = $this->makeAgent('A-002', 'L2', ['status' => 'awaiting_fee']);
        $fee = AgentJoinFee::create(['number' => 'JF-0001', 'agent_id' => $child->id, 'rank' => ['code' => 'L2', 'name' => 'x'], 'amount_jpy' => 398000,
            'tax_rate' => '0.1', 'tax_jpy' => 36181, 'issuer' => [], 'issued_on' => '2026-12-01', 'due_on' => '2026-12-15']);
        app(JoinFees::class)->markPaid($fee, '2026-12-10', null, $this->admin);
        $this->assertSame([null, null], [$fee->fresh()->referral_rate, $fee->fresh()->referral_amount]);
    }

    /** 報酬が月額費用を下回る月は差引がマイナスになり、精算は「請求」として確定される */
    public function test_negative_net_becomes_an_invoice(): void
    {
        $this->completed($this->merchant, '0.01', '15000000', '2026-12-02 10:00');   // ¥150,000 × 0.2 % = ¥300
        $r = app(Rewards::class)->forMonth($this->agent, '2026-12');
        $this->assertSame([300, 3000, -2700], [$r['total'], $r['monthly_fee'], $r['net']]);
        $this->travelTo(Carbon::parse('2027-01-02 10:00'));
        $s = collect(app(Settlements::class)->confirm('2026-12', $this->admin))->firstWhere('agent_id', $this->agent->id);
        $this->assertSame(['invoice', -2700, 'unpaid', null], [$s->kind, (int) $s->net, $s->status, $s->bank]);
        $this->assertSame('2027-01-31', $s->due_on->toDateString());
        // confirming again creates nothing more
        app(Settlements::class)->confirm('2026-12', $this->admin);
        $this->assertSame(1, AgentSettlement::where('agent_id', $this->agent->id)->count());
    }

    /** 月額費用は利用開始月から満額計上され、利用開始前に終わった月には計上されない */
    public function test_monthly_fee_starts_in_the_month_of_registration(): void
    {
        $this->agent->forceFill(['activated_at' => Carbon::parse('2026-12-31 23:59:59')])->save();
        $this->assertSame(3000, app(Rewards::class)->forMonth($this->agent, '2026-12')['monthly_fee']);
        $this->agent->forceFill(['activated_at' => Carbon::parse('2027-01-01 00:00:00')])->save();
        $this->assertSame(0, app(Rewards::class)->forMonth($this->agent->fresh(), '2026-12')['monthly_fee']);
    }

    /** 加盟金入金待ちの代理店、月額0円で報酬のない代理店は精算対象にならない */
    public function test_agents_waiting_for_the_join_fee_or_with_nothing_are_not_settled(): void
    {
        $waiting = $this->makeAgent('A-002', 'L2', ['status' => 'awaiting_fee']);
        $master = $this->makeAgent('A-003', 'L5');   // no monthly fee
        $this->travelTo(Carbon::parse('2027-01-02 10:00'));
        $ids = app(Settlements::class)->pending('2026-12')->pluck('agent.id')->all();
        $this->assertContains($this->agent->id, $ids);
        $this->assertNotContains($waiting->id, $ids);
        $this->assertNotContains($master->id, $ids);
    }

    /** 月が終わる前（月末23:59:59）は精算を確定できない */
    public function test_settlement_waits_for_the_month_end(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 23:59:59'));
        $this->assertNotEmpty(app(Settlements::class)->blockers('2026-12'));
        $this->travelTo(Carbon::parse('2027-01-01 00:00:00'));
        $this->assertSame([], app(Settlements::class)->blockers('2026-12'));
    }
}
