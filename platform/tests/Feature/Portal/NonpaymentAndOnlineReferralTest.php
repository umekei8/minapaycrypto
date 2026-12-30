<?php

namespace Tests\Feature\Portal;

use App\Mail\AgentMerchantUnpaidMail;
use App\Mail\MerchantStatusMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\FeeInvoice;
use App\Models\MerchantInitialFee;
use App\Models\MerchantUser;
use App\Models\MonthClose;
use App\Models\Setting;
use App\Services\Agents\Rewards;
use App\Services\Agents\Settlements;
use App\Services\Banking\Receivables;
use App\Services\Billing\Dunning;
use App\Services\Billing\Nonpayment;
use App\Services\Merchants\OnlineFees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/**
 * Owner, 2026-12-30: unpaid platform fees suspend the merchant at due + 2 months and terminate it at + 3 months,
 * the referring agent is asked to press the merchant; online-only plan fees earn the agent's referral reward (037).
 */
class NonpaymentAndOnlineReferralTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private Agent $agent;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00'));
        $this->setUpMerchant();
        $this->agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::where('code', 'L1')->value('id'), 'business_type' => 'corp',
            'company' => '株式会社エージェント', 'representative' => 'x', 'email' => 'agent@example.com', 'phone' => '03-0000-0000']);   // refers at 5 %
        $this->merchant->update(['agent_id' => $this->agent->id, 'usage' => 'online', 'online_fees_from' => '2026-12-01']);
        $this->admin = AdminUser::create(['name' => 'k', 'email' => 'k@example.com', 'password' => 'correct-horse-42', 'role' => 'super']);
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => ['company' => '株式会社テスト運営', 'postal' => '100-0001', 'address' => '東京都千代田区1-1',
            'registration_number' => 'T1234567890123', 'bank' => 'テスト銀行 本店 普通 1234567']]);
    }

    private function invoice(string $number, string $due, array $over = []): FeeInvoice
    {
        $close = MonthClose::firstOrCreate(['period' => '2026-11'], ['status' => 'confirmed', 'rates' => [], 'rates_fetched_at' => '2026-11-30 23:59', 'confirmed_at' => '2026-12-01 09:00']);

        return FeeInvoice::forceCreate($over + ['number' => $number, 'merchant_id' => $this->merchant->id, 'month_close_id' => $close->id, 'period' => '2026-11',
            'lines' => [], 'issuer' => [], 'subtotal_jpy' => 11000, 'tax_jpy' => 1100, 'total_jpy' => 12100, 'tax_rate' => '0.1000', 'online_monthly_jpy' => 10000,
            'issued_on' => '2026-12-01', 'due_on' => $due, 'status' => 'unpaid']);
    }

    private function initialFee(): MerchantInitialFee
    {
        return MerchantInitialFee::create(['number' => 'OF-0001', 'merchant_id' => $this->merchant->id, 'amount_jpy' => 43780, 'tax_rate' => '0.1000',
            'tax_jpy' => 3980, 'issuer' => [], 'issued_on' => '2026-12-01', 'due_on' => '2026-12-15']);
    }

    public function test_online_fees_earn_the_referral_reward_and_are_stamped_by_the_settlement(): void
    {
        $fee = $this->initialFee();
        $inv = $this->invoice('FI-2026-11-0001', '2026-12-31');
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->assertTrue(app(OnlineFees::class)->markPaid($fee, '2026-12-10', null, $this->admin));
        $this->assertTrue(app(Receivables::class)->pay('fee', $inv, '2026-12-12', null, $this->admin));

        $fee->refresh();
        $inv->refresh();
        $this->assertSame([$this->agent->id, 43780, 2189], [$fee->referral_agent_id, $fee->referral_base, $fee->referral_amount]);   // 43,780 × 5 %
        $this->assertSame([11000, 550], [$inv->referral_base, $inv->referral_amount]);   // (10,000 + tax) × 5 %

        $dec = app(Rewards::class)->forMonth($this->agent, '2026-12');
        $this->assertSame(2739, $dec['referral']['amount']);
        $this->assertSame(['online_initial', 'online_monthly'], $dec['referral']['rows']->pluck('kind')->all());

        // the agent sees both lines on its rewards page
        $user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => 'a', 'email' => 'au@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $this->actingAs($user, 'agent')->get('/agent/rewards?period=2026-12')->assertOk()
            ->assertSee('オンライン初期費用')->assertSee('オンライン月額費用')->assertSee('加盟店紹介報酬');

        // reverting a payment before the settlement clears the reward
        app(Receivables::class)->unpay('fee', $inv, 'テスト', $this->admin);
        $this->assertNull($inv->fresh()->referral_amount);
        app(Receivables::class)->pay('fee', $inv->fresh(), '2026-12-12', null, $this->admin);

        $this->travelTo(Carbon::parse('2027-01-01 09:00:00'));
        app(Settlements::class)->confirm('2026-12', $this->admin);
        $s = \App\Models\AgentSettlement::where('agent_id', $this->agent->id)->where('period', '2026-12')->first();
        $this->assertSame(2739, $s->referral_amount);
        $this->assertSame([$s->id, $s->id], [$fee->fresh()->agent_settlement_id, $inv->fresh()->agent_settlement_id]);
        $this->assertSame(['online_initial', 'online_monthly'], collect($s->details['referral'])->pluck('kind')->all());
        $this->assertSame(0, app(Rewards::class)->forMonth($this->agent, '2027-01')['referral']['amount']);   // never twice

        // once paid out, the payment can no longer be reverted
        $this->expectException(\DomainException::class);
        app(Receivables::class)->unpay('fee', $inv->fresh(), 'テスト', $this->admin);
    }

    public function test_no_referral_reward_without_a_referring_agent_or_an_online_fee(): void
    {
        $this->merchant->update(['agent_id' => null]);
        $fee = $this->initialFee();
        app(OnlineFees::class)->markPaid($fee, '2026-12-10', null, $this->admin);
        $this->assertNull($fee->fresh()->referral_amount);

        $this->merchant->update(['agent_id' => $this->agent->id]);
        $inv = $this->invoice('FI-2026-11-0002', '2026-12-31', ['online_monthly_jpy' => 0]);
        app(Receivables::class)->pay('fee', $inv, '2026-12-12', null, $this->admin);
        $this->assertNull($inv->fresh()->referral_amount);
    }

    public function test_unpaid_fees_notify_the_agent_then_suspend_and_lift_automatically(): void
    {
        $inv = $this->invoice('FI-2026-11-0001', '2026-12-31');
        $np = app(Nonpayment::class);

        $this->travelTo(Carbon::parse('2027-01-07 10:00:00'));
        app(Dunning::class)->run();   // second reminder to the merchant
        $this->assertSame(1, $np->run()['agent_notices']);
        Mail::assertSent(AgentMerchantUnpaidMail::class, fn ($m) => $m->hasTo('agent@example.com') && $m->kind === 'overdue' && str_contains($m->render(), '督促をお願いいたします'));
        $this->assertSame(0, $np->run()['agent_notices']);   // once per invoice

        // the agent sees the unpaid fee in its merchant list
        $user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => 'a', 'email' => 'au@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $this->actingAs($user, 'agent')->get('/agent/merchants')->assertOk()->assertSee('利用料未納');

        $this->travelTo(Carbon::parse('2027-02-27 10:00:00'));
        $this->assertSame(0, $np->run()['suspended']);
        $this->travelTo(Carbon::parse('2027-02-28 10:00:00'));   // due + 2 months
        $this->assertSame(1, $np->run()['suspended']);
        $m = $this->merchant->fresh();
        $this->assertSame('suspended', $m->status);
        $this->assertNotNull($m->nonpayment_suspended_at);
        $this->assertFalse(MerchantUser::make(['merchant_id' => $m->id, 'status' => 'active'])->canLogIn());
        Mail::assertSent(MerchantStatusMail::class, fn ($mail) => $mail->variant() === 'suspended');
        Mail::assertSent(AgentMerchantUnpaidMail::class, fn ($mail) => $mail->kind === 'suspended');

        // paid: lifted on the next run
        app(Receivables::class)->pay('fee', $inv, '2027-03-02', null, $this->admin);
        $this->travelTo(Carbon::parse('2027-03-03 10:00:00'));
        $this->assertSame(1, $np->run()['resumed']);
        $this->assertSame(['active', null], [$this->merchant->fresh()->status, $this->merchant->fresh()->nonpayment_suspended_at]);
        Mail::assertSent(MerchantStatusMail::class, fn ($mail) => $mail->variant() === 'resumed');
    }

    public function test_three_months_unpaid_terminates_and_stops_the_online_monthly_fee(): void
    {
        $this->invoice('FI-2026-11-0001', '2026-12-31');
        $np = app(Nonpayment::class);
        $this->travelTo(Carbon::parse('2027-03-31 10:00:00'));   // due + 3 months, never run before: straight to termination
        $out = $np->run();
        $this->assertSame([0, 1], [$out['suspended'], $out['terminated']]);
        $m = $this->merchant->fresh();
        $this->assertSame('terminated', $m->status);
        $this->assertSame('2027-03-31', $m->online_fees_until->toDateString());
        $this->assertFalse($m->isActive());
        Mail::assertSent(MerchantStatusMail::class, fn ($mail) => $mail->variant() === 'terminated' && str_contains($mail->render(), '3か月続いたため'));
        Mail::assertSent(AgentMerchantUnpaidMail::class, fn ($mail) => $mail->kind === 'terminated');
        $this->assertTrue(AuditLog::where('action', 'merchant.terminated')->exists());

        $this->assertSame(0, $np->run()['terminated']);   // once
        $this->actingAs($this->admin, 'admin')->get('/admin/merchants/'.$m->id)->assertOk()->assertSee('解約');
        $this->actingAs($this->admin, 'admin')->get('/admin/merchants?status=terminated')->assertOk()->assertSee($m->store_name);
    }

    public function test_an_operator_suspension_is_never_lifted_by_the_rule(): void
    {
        $inv = $this->invoice('FI-2026-11-0001', '2026-12-31');
        $this->actingAs($this->admin, 'admin')->post('/admin/merchants/'.$this->merchant->id.'/suspend', ['reason' => '調査中'])->assertRedirect();
        $this->travelTo(Carbon::parse('2027-02-28 10:00:00'));
        app(Nonpayment::class)->run();
        $this->assertSame('調査中', $this->merchant->fresh()->suspend_reason);   // kept, not replaced
        app(Receivables::class)->pay('fee', $inv, '2027-02-28', null, $this->admin);
        $this->assertSame(0, app(Nonpayment::class)->run()['resumed']);
        $this->assertSame('suspended', $this->merchant->fresh()->status);
    }
}
