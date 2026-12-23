<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\AgentRank;
use App\Models\AgentRankHistory;
use App\Models\AgentSettlement;
use App\Models\AgentUser;
use App\Models\BusinessCardOrder;
use App\Models\Merchant;
use App\Models\Setting;
use App\Models\TerminalShipment;
use App\Services\Agents\JoinFees;
use App\Services\Agents\Onboarding;
use App\Services\Agents\Rewards;
use App\Services\Agents\Settlements;
use App\Services\Terminals\Shipments;
use App\Support\PaymentView;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/**
 * 代理店精算 integrity: rows dated into a confirmed month are carried (never lost, never twice), the monthly fee
 * follows activation, rank history drives the rates, confirmed months show their settlement, negative yen and
 * cancellations of earlier charges read clearly.
 */
class AgentSettlementIntegrityTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private const STALE = '状態が変わったため操作できませんでした。画面を更新してください。';

    private Agent $agent;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00'));
        $this->setUpMerchant();
        $this->agent = $this->makeAgent('A-001', 'L1');   // ¥20,000 / unit, ¥3,000 a month, refers at 5 %
        $this->merchant->update(['agent_id' => $this->agent->id]);
        $this->admin = AdminUser::create(['name' => 'k', 'email' => 'k@example.com', 'password' => 'correct-horse-42', 'role' => 'super']);
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => ['company' => '株式会社テスト運営', 'postal' => '100-0001', 'address' => '東京都千代田区1-1',
            'registration_number' => 'T1234567890123', 'bank' => 'テスト銀行 本店 普通 1234567']]);
    }

    private function makeAgent(string $code, string $rank, array $extra = []): Agent
    {
        return Agent::create($extra + ['code' => $code, 'agent_rank_id' => AgentRank::where('code', $rank)->value('id'), 'business_type' => 'corp',
            'company' => '株式会社'.$code, 'representative' => 'x', 'email' => strtolower($code).'@example.com', 'phone' => '03-0000-0000']);
    }

    private function shipped(int $qty, string $on): TerminalShipment
    {
        return TerminalShipment::create(['number' => TerminalShipment::nextNumber(), 'merchant_id' => $this->merchant->id, 'agent_id' => $this->agent->id,
            'quantity' => $qty, 'ship_to' => [], 'due_on' => $on, 'status' => 'shipped', 'source' => 'admin', 'shipped_on' => $on]);
    }

    private function settlement(Agent $agent, string $period): ?AgentSettlement
    {
        return AgentSettlement::where('agent_id', $agent->id)->where('period', $period)->first();
    }

    /** 確定済みの月に後から登録された出荷は失われず、次に確定する月に1回だけ含まれる */
    public function test_a_shipment_back_dated_into_a_confirmed_month_is_carried_once(): void
    {
        $this->shipped(1, '2026-12-03');
        $this->travelTo(Carbon::parse('2027-01-02 10:00:00'));
        app(Settlements::class)->confirm('2026-12', $this->admin);
        $dec = $this->settlement($this->agent, '2026-12');
        $this->assertSame([20000, 17000], [$dec->terminal_amount, $dec->net]);

        // the ship date is registered afterwards, back-dated into December
        $late = $this->shipped(2, '2026-12-28');
        $rewards = app(Rewards::class);
        $jan = $rewards->forMonth($this->agent, '2027-01');
        $this->assertSame([2, 40000, 40000], [$jan['terminal']['units'], $jan['terminal']['amount'], $jan['carried']]);
        $this->assertTrue($jan['terminal']['rows']->first()['carried']);
        $this->assertSame(40000, $rewards->forMonth($this->agent, '2026-12')['later']);
        $this->assertSame([], app(Settlements::class)->pending('2026-12')->all());   // December is not reopened

        // December keeps showing what was settled, with the difference announced
        $user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => 'n', 'email' => 'u@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($user, 'agent')->get('/agent/rewards?period=2026-12')->assertOk()->assertSee('確定済みです（'.$dec->number.'）', false)
            ->assertSee('¥17,000')->assertSee('確定後に変動あり：差額 ¥40,000（翌月以降の精算に含めます）');
        $this->actingAs($user, 'agent')->get('/agent/rewards?period=2027-01')->assertOk()->assertSee('2026-12-28')->assertSee(Rewards::CARRIED_NOTE);
        $this->actingAs($this->admin, 'admin')->get('/admin/agent-rewards/'.$this->agent->id.'?period=2026-12')->assertOk()->assertSee('確定後に変動あり：差額 ¥40,000');
        $this->actingAs($this->admin, 'admin')->get('/admin/agent-rewards?period=2026-12')->assertOk()->assertSee('確定後に変動あり：差額 ¥40,000');
        $this->actingAs($this->admin, 'admin')->get('/admin/agent-settlements/'.$dec->number)->assertOk()->assertSee('確定後に変動あり：差額 ¥40,000');

        // January takes it once: stamped with January's settlement, gone from February, December unchanged
        $this->travelTo(Carbon::parse('2027-02-02 10:00:00'));
        app(Settlements::class)->confirm('2027-01', $this->admin);
        $janS = $this->settlement($this->agent, '2027-01');
        $this->assertSame([40000, 37000], [$janS->terminal_amount, $janS->net]);
        $this->assertTrue($janS->details['terminal'][0]['carried']);
        $this->assertSame($janS->id, $late->fresh()->agent_settlement_id);
        $this->assertSame($dec->id, TerminalShipment::where('number', 'S-0001')->value('agent_settlement_id'));
        $this->assertSame(0, $rewards->forMonth($this->agent, '2027-02')['terminal']['amount']);
        $this->assertSame(0, $rewards->forMonth($this->agent, '2026-12')['later']);
        $this->assertSame(20000, $rewards->statement($this->agent, '2026-12')['terminal']['amount']);
        $this->assertSame(17000, $dec->fresh()->net);
    }

    /** 確定後に過去日付で入金登録された加盟金の紹介報酬も、次に確定する月に含まれる（監査 s2） */
    public function test_a_join_fee_paid_on_a_date_in_a_confirmed_month_still_earns_the_referral_reward(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 10:00:00'));
        $new = $this->makeAgent('A-002', 'L2', ['referrer_agent_id' => $this->agent->id, 'status' => 'awaiting_fee']);
        $fee = app(JoinFees::class)->issue($new, $this->admin);
        $this->travelTo(Carbon::parse('2027-01-01 09:00:00'));
        app(Settlements::class)->confirm('2026-12', $this->admin);
        $this->assertNull($this->settlement($new, '2026-12'));   // waiting for its fee: no monthly fee, nothing to settle

        $this->travelTo(Carbon::parse('2027-01-05 09:00:00'));
        $this->assertTrue(app(JoinFees::class)->markPaid($fee, '2026-12-30', null, $this->admin));   // bank statement booked on 12/30
        $this->assertSame(19900, (int) $fee->fresh()->referral_amount);   // 398,000 × 5 %
        $jan = app(Rewards::class)->forMonth($this->agent, '2027-01');
        $this->assertSame([19900, 19900], [$jan['referral']['amount'], $jan['carried']]);
        $this->travelTo(Carbon::parse('2027-02-01 09:00:00'));
        app(Settlements::class)->confirm('2027-01', $this->admin);
        $this->assertSame(19900, $this->settlement($this->agent, '2027-01')->referral_amount);
        $this->assertSame($this->settlement($this->agent, '2027-01')->id, $fee->fresh()->agent_settlement_id);
        $this->assertSame(0, $this->settlement($this->agent, '2026-12')->referral_amount);
        // the new agent pays its fee from January, the month it started
        $this->assertSame(10000, $this->settlement($new, '2027-01')->monthly_fee);
    }

    /** 加盟金入金待ちの代理店に月額費用はかからず、結果は確定する時期に左右されない */
    public function test_the_monthly_fee_follows_activation_not_the_status_at_confirmation(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $waiting = $this->makeAgent('A-002', 'L2', ['status' => 'awaiting_fee']);
        $this->assertNull($waiting->activated_at);
        $this->travelTo(Carbon::parse('2027-01-02 10:00:00'));
        $this->assertSame(0, app(Rewards::class)->forMonth($waiting, '2026-12')['monthly_fee']);
        $this->actingAs($this->admin, 'admin')->get('/admin/agent-rewards?period=2026-12')->assertOk()
            ->assertDontSee('−¥10,000')->assertDontSee('¥-');
        $this->assertNotContains($waiting->id, app(Settlements::class)->pending('2026-12')->pluck('agent.id')->all());

        // started in January (operator's decision or the payment): December still owes nothing, January is charged in full
        app(JoinFees::class)->activate($waiting, $this->admin, 'テスト');
        $waiting->refresh();
        $this->assertSame('2027-01-02 10:00:00', $waiting->activated_at->format('Y-m-d H:i:s'));
        $this->assertNotContains($waiting->id, app(Settlements::class)->pending('2026-12')->pluck('agent.id')->all());
        $this->assertSame(10000, app(Rewards::class)->forMonth($waiting, '2027-01')['monthly_fee']);

        // suspended agents are still charged (policy), whatever their status when the month is confirmed
        $waiting->update(['status' => 'suspended']);
        $this->assertSame(10000, app(Rewards::class)->forMonth($waiting->fresh(), '2027-01')['monthly_fee']);
        $this->assertSame('2027-01-02 10:00:00', $waiting->fresh()->activated_at->format('Y-m-d H:i:s'));
    }

    /** 代理登録（加盟金あり）の代理店は入金待ちで作られ、利用開始日時を持たない */
    public function test_onboarding_with_a_join_fee_leaves_the_agent_unactivated(): void
    {
        [$agent] = app(Onboarding::class)->create(['agent_rank_id' => AgentRank::where('code', 'L2')->value('id'), 'business_type' => 'corp',
            'company' => '新規', 'representative' => 'x', 'email' => 'n@example.com', 'phone' => '03-0000-0000'], '新規', $this->admin);
        $this->assertSame(['awaiting_fee', null], [$agent->status, $agent->activated_at]);
        [$free] = app(Onboarding::class)->create(['agent_rank_id' => AgentRank::where('code', 'L1')->value('id'), 'business_type' => 'corp',
            'company' => '無料', 'representative' => 'x', 'email' => 'f@example.com', 'phone' => '03-0000-0000'], '無料', $this->admin);
        $this->assertSame('active', $free->status);
        $this->assertNotNull($free->activated_at);
    }

    /** ランク変更：各出荷・入金はその日のランク、月額費用は月初のランクで計算する */
    public function test_rank_changes_apply_from_their_date(): void
    {
        $this->assertSame(1, AgentRankHistory::where('agent_id', $this->agent->id)->count());   // written on registration
        $this->shipped(1, '2026-12-05');                                                       // L1: ¥20,000
        $this->travelTo(Carbon::parse('2026-12-15 14:00:00'));
        $l2 = AgentRank::where('code', 'L2')->value('id');
        $this->actingAs($this->admin, 'admin')->put('/admin/agents/'.$this->agent->id, ['agent_rank_id' => $l2, 'business_type' => 'corp', 'company' => '株式会社A-001',
            'representative' => 'x', 'email' => 'a-001@example.com', 'phone' => '03-0000-0000', 'address' => '東京都'])->assertSessionHasNoErrors();
        $this->assertSame(2, AgentRankHistory::where('agent_id', $this->agent->id)->count());
        $this->shipped(1, '2026-12-15');                                                       // changed that day: L2 ¥30,000

        // a referral paid on 12/14 uses L1's 5 %, on 12/16 L2's 6 %
        foreach (['A-002' => '2026-12-14', 'A-003' => '2026-12-16'] as $code => $paid) {
            $child = $this->makeAgent($code, 'L2', ['referrer_agent_id' => $this->agent->id, 'status' => 'awaiting_fee']);
            $fee = app(JoinFees::class)->issue($child, $this->admin);
            app(JoinFees::class)->markPaid($fee, $paid, null, $this->admin);
        }
        $this->assertSame([19900, 23880], AgentJoinFee::orderBy('id')->pluck('referral_amount')->map(fn ($v) => (int) $v)->all());

        $r = app(Rewards::class)->forMonth($this->agent->fresh(), '2026-12');
        $this->assertSame([20000, 30000], $r['terminal']['rows']->pluck('unit')->all());
        $this->assertSame(['L1', 3000], [$r['rank']->code, $r['monthly_fee']]);   // the rank on December 1st
        $this->assertSame(['L2', 10000], [app(Rewards::class)->forMonth($this->agent->fresh(), '2027-01')['rank']->code,
            app(Rewards::class)->forMonth($this->agent->fresh(), '2027-01')['monthly_fee']]);

        // once confirmed, a later rank change does not alter what the screens show for December
        $this->travelTo(Carbon::parse('2027-01-02 10:00:00'));
        app(Settlements::class)->confirm('2026-12', $this->admin);
        $net = $this->settlement($this->agent, '2026-12')->net;
        $this->agent->fresh()->update(['agent_rank_id' => AgentRank::where('code', 'L5')->value('id')]);
        AgentRankHistory::where('agent_id', $this->agent->id)->update(['agent_rank_id' => AgentRank::where('code', 'L5')->value('id')]);   // even a rewritten history
        $this->assertSame($net, app(Rewards::class)->statement($this->agent->fresh(), '2026-12')['net']);
        $this->actingAs($this->admin, 'admin')->get('/admin/agent-rewards?period=2026-12')->assertOk()->assertSee(PaymentView::signedYen($net));
    }

    /** マイナスは −¥ で表示し、前月のご請求の取消だけの月はその旨を表示する */
    public function test_negative_yen_and_cancellations_of_an_earlier_months_charge(): void
    {
        $this->assertSame("\u{2212}¥1,340", PaymentView::signedYen(-1340));
        $this->assertSame('¥1,340', PaymentView::signedYen(1340));
        $this->travelTo(Carbon::parse('2026-12-31 22:00:00'));
        $o = BusinessCardOrder::create(['number' => 'BC-0900', 'agent_id' => $this->agent->id, 'quantity' => 4, 'unit_price_jpy' => 275, 'subtotal_jpy' => 1100,
            'shipping_jpy' => 240, 'total_jpy' => 1340, 'tax_jpy' => 121, 'card' => [], 'ship_to' => [], 'payee' => [], 'due_on' => '2027-01-07']);
        $this->travelTo(Carbon::parse('2027-01-02 12:00:00'));
        $o->update(['status' => 'canceled', 'canceled_at' => now(), 'cancel_reason' => '代理店によるキャンセル']);

        $b = app(Rewards::class)->forMonth($this->agent, '2027-01')['billing'];
        $this->assertTrue($b['only_earlier_cancellations']);
        $this->assertStringContainsString('取消：名刺 4個（2026-12-31 ご請求分）', $b['rows'][0]['label']);
        $this->assertFalse(app(Rewards::class)->forMonth($this->agent, '2026-12')['billing']['only_earlier_cancellations']);

        $user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => 'n', 'email' => 'u@example.com', 'password' => 'correct-horse-42']);
        $page = $this->actingAs($user, 'agent')->get('/agent/rewards?period=2027-01')->assertOk();
        $page->assertSee('取消：名刺 4個（2026-12-31 ご請求分）')->assertSee('前月以前のご請求の取消のみ')->assertSee("\u{2212}¥1,340")->assertDontSee('¥-');
        $this->actingAs($this->admin, 'admin')->get('/admin/agent-rewards?period=2027-01')->assertOk()
            ->assertSee('前月以前のご請求の取消のみ')->assertDontSee('¥-');
        // December still shows the charge
        $this->actingAs($user, 'agent')->get('/agent/rewards?period=2026-12')->assertOk()->assertSee('名刺 4個')->assertSee('¥1,340');
    }

    /** 確定の二重送信は500にならず「確定済み」と表示する。月は順に確定する */
    public function test_double_confirmation_and_order_of_months(): void
    {
        $this->travelTo(Carbon::parse('2027-03-02 10:00:00'));
        app(Settlements::class)->confirm('2026-12', $this->admin);   // a first month confirmed: later ones go in order
        $this->assertSame(['2027年1月分が未確定です。先に確定してください。'], array_values(array_filter(app(Settlements::class)->blockers('2027-02'),
            fn ($b) => str_contains($b, '未確定'))));
        $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/confirm', ['period' => '2027-01'])->assertSessionHas('status');
        $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/confirm', ['period' => '2027-01'])
            ->assertRedirect()->assertSessionHas('error', '2027年1月分は確定済みです。');
        $this->assertSame(1, AgentSettlement::where('period', '2027-01')->count());
        $this->assertSame([], app(Settlements::class)->blockers('2027-02'));
    }

    /** 状態が変わった後の操作（出荷・取消・入金・取消）は409ではなく、画面の更新を促す */
    public function test_stale_actions_redirect_with_a_message(): void
    {
        $s = TerminalShipment::create(['number' => 'S-0001', 'merchant_id' => $this->merchant->id, 'agent_id' => $this->agent->id, 'quantity' => 1,
            'ship_to' => [], 'due_on' => '2026-12-05', 'status' => 'canceled', 'source' => 'admin', 'canceled_at' => now()]);
        $this->actingAs($this->admin, 'admin')->post('/admin/shipping/S-0001/cancel', ['reason' => 'x'])->assertSessionHas('error', self::STALE);
        $this->actingAs($this->admin, 'admin')->post('/admin/shipping/S-0001/ship', ['shipped_on' => '2026-12-01', 'carrier' => 'ヤマト運輸', 'terminal_ids' => [1]])
            ->assertSessionHas('error', self::STALE);
        $this->assertFalse(app(Shipments::class)->cancel($s, 'x', $this->admin));

        $child = $this->makeAgent('A-002', 'L2', ['status' => 'awaiting_fee']);
        $fee = app(JoinFees::class)->issue($child, $this->admin);
        $this->assertTrue(app(JoinFees::class)->void($fee, '重複', $this->admin));
        $this->assertFalse(app(JoinFees::class)->markPaid($fee, '2026-12-01', null, $this->admin));
        $this->actingAs($this->admin, 'admin')->post('/admin/join-fees/'.$fee->number.'/paid', ['paid_on' => '2026-12-01'])->assertSessionHas('error', self::STALE);
        $this->actingAs($this->admin, 'admin')->post('/admin/join-fees/'.$fee->number.'/void', ['reason' => 'x'])->assertSessionHas('error', self::STALE);
        $this->assertSame('void', $fee->fresh()->status);
        $this->assertSame('awaiting_fee', $child->fresh()->status);
    }

    /** 出荷指示の番号は加盟店をまたいで重複せず、最大の番号の次になる */
    public function test_shipment_numbers_are_unique_across_merchants(): void
    {
        TerminalShipment::create(['number' => 'S-0007', 'merchant_id' => $this->merchant->id, 'agent_id' => null, 'quantity' => 1,
            'ship_to' => [], 'due_on' => '2026-12-05', 'source' => 'admin']);
        TerminalShipment::create(['number' => 'S-0003', 'merchant_id' => $this->merchant->id, 'agent_id' => null, 'quantity' => 1,
            'ship_to' => [], 'due_on' => '2026-12-05', 'source' => 'admin']);   // the latest row is not the highest number
        $other = Merchant::create(['code' => 'M-0099', 'business_type' => 'corp', 'company' => '別', 'store_name' => '別店', 'industry' => 'retail',
            'usage' => 'terminal', 'representative' => 'x', 'email' => 'o@example.com', 'phone' => '03', 'enabled_currencies' => ['BTC']]);
        $shipments = app(Shipments::class);
        $a = $shipments->request($this->merchant, 1, 'admin', $this->admin);
        $b = $shipments->request($other, 1, 'admin', $this->admin);
        $this->assertSame(['S-0008', 'S-0009'], [$a->number, $b->number]);
    }
}
