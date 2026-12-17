<?php

namespace Tests\Feature\Portal;

use App\Mail\AgentSettlementMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentRankTerm;
use App\Models\AgentSettlement;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\TerminalShipment;
use App\Services\Agents\Settlements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class AgentSettlementTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private Agent $agent;

    private Agent $idle;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00'));
        $this->setUpMerchant();
        $rank = AgentRank::orderBy('sort')->firstOrFail();   // L1: ¥20,000 per terminal, 0.2%, ¥3,000 a month (tax-inclusive)
        $make = fn ($code, $email) => Agent::create(['code' => $code, 'agent_rank_id' => $rank->id, 'business_type' => 'corp', 'company' => "代理店{$code}",
            'representative' => 'x', 'email' => $email, 'phone' => '03-0000-0000']);
        $this->agent = $make('A-001', 'a1@example.com');
        $this->agent->update(['bank_account' => ['bank' => 'みなと銀行', 'bank_code' => '0001', 'branch' => '本店', 'branch_code' => '001',
            'type' => 'ordinary', 'number' => '1234567', 'holder' => 'カ）リンク']]);
        $this->idle = $make('A-002', 'a2@example.com');
        $this->merchant->update(['agent_id' => $this->agent->id]);
        TerminalShipment::create(['number' => 'S-0001', 'merchant_id' => $this->merchant->id, 'agent_id' => $this->agent->id, 'quantity' => 1,
            'ship_to' => [], 'due_on' => '2026-12-05', 'status' => 'shipped', 'source' => 'admin', 'shipped_on' => '2026-12-03']);
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $p->forceFill(['status' => 'confirmed', 'received_amount' => '0.001', 'rate_jpy' => '15000000', 'confirmed_at' => Carbon::parse('2026-12-10')])->save();
        $this->admin = AdminUser::create(['name' => 'k', 'email' => 'k@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => ['company' => '株式会社ガネッチ', 'postal' => '100-0001', 'address' => '東京都千代田区1-1',
            'registration_number' => 'T1234567890123', 'bank' => 'みなと銀行 本店 普通 7654321']]);
    }

    public function test_a_month_is_confirmed_once_after_it_ends(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-31 12:00:00'));
        $this->assertNotEmpty(app(Settlements::class)->blockers('2026-12'));
        $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/confirm', ['period' => '2026-12'])->assertSessionHas('error');

        $this->travelTo(Carbon::parse('2027-01-05 10:00:00'));
        Agent::create(['code' => 'A-003', 'agent_rank_id' => $this->agent->agent_rank_id, 'business_type' => 'corp', 'company' => '新規',
            'representative' => 'x', 'email' => 'a3@example.com', 'phone' => '03-0000-0000']);   // registered after the month: not settled
        $this->actingAs($this->admin, 'admin')->get('/admin/agent-rewards?period=2026-12')->assertOk()->assertSee('2026年12月分を確定する');
        $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/confirm', ['period' => '2026-12'])->assertSessionHas('status');

        $s = AgentSettlement::where('agent_id', $this->agent->id)->firstOrFail();
        // ¥20,000 + ¥15,000 × 0.2% = ¥20,030, − ¥3,000 = ¥17,030, paid at the end of January
        $this->assertSame(['PN-2612-0001', 'payout', 20000, 30, 3000, 17030, '2027-01-31', 'unpaid'],
            [$s->number, $s->kind, $s->terminal_amount, $s->continuing_amount, $s->monthly_fee, $s->net, $s->due_on->toDateString(), $s->status]);
        $this->assertSame('1234567', $s->bank['number']);
        $this->assertStringNotContainsString('1234567', (string) \Illuminate\Support\Facades\DB::table('agent_settlements')->where('id', $s->id)->value('bank'));   // stored encrypted
        $i = AgentSettlement::where('agent_id', $this->idle->id)->firstOrFail();
        $this->assertSame(['PN-2612-0002', 'invoice', -3000, 3000], [$i->number, $i->kind, $i->net, $i->amount()]);
        $this->assertSame(2, AgentSettlement::count());
        Mail::assertSent(AgentSettlementMail::class, 2);
        Mail::assertSent(AgentSettlementMail::class, fn ($m) => $m->hasTo('a2@example.com') && str_contains($m->envelope()->subject, '月額費用のご請求'));

        // nothing left to confirm; the figures stay even if data changes later
        $this->assertCount(0, app(Settlements::class)->confirm('2026-12', $this->admin));
        AgentRankTerm::query()->update(['monthly_fee' => 9999]);
        $this->assertSame(17030, $s->fresh()->net);

        $this->actingAs($this->admin, 'admin')->get('/admin/agent-settlements/PN-2612-0001')->assertOk()->assertSee('支払通知書')->assertSee('¥17,030')
            ->assertSee('内消費税10% ¥272');   // 3,000 × 10/110 = 272.7
        $this->actingAs($this->admin, 'admin')->get('/admin/agent-settlements/PN-2612-0002')->assertOk()->assertSee('請求書')->assertSee('T1234567890123');
        $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/PN-2612-0001/paid', ['paid_on' => '2027-01-29'])->assertSessionHasErrors('paid_on');   // future
        $this->travelTo(Carbon::parse('2027-01-29 15:00:00'));
        $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/PN-2612-0001/paid', ['paid_on' => '2027-01-29', 'payment_note' => '振込'])->assertSessionHas('status');
        $this->assertSame(['paid', '2027-01-29'], [$s->fresh()->status, $s->fresh()->paid_on->toDateString()]);
        $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/PN-2612-0001/paid', ['paid_on' => '2027-01-29'])->assertStatus(409);

        $support = AdminUser::create(['name' => 's', 'email' => 's@example.com', 'password' => 'correct-horse-42', 'role' => 'support']);
        $this->actingAs($support, 'admin')->post('/admin/agent-settlements/PN-2612-0002/paid', ['paid_on' => '2027-01-29'])->assertForbidden();
    }

    public function test_transfer_file_in_zengin_format(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2027-01-05 10:00:00'));
        app(Settlements::class)->confirm('2026-12', $this->admin);

        // no source account yet
        $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/transfer', ['period' => '2026-12', 'transfer_on' => '2027-01-29'])->assertSessionHas('error');
        $this->actingAs($this->admin, 'admin')->get('/admin/agent-settlements/source')->assertForbidden();   // accounting cannot change it

        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $src = ['requester_code' => '1234567890', 'requester_name' => 'ガネッチ（カ', 'bank_code' => '0005', 'bank_name' => 'ミナトギンコウ',
            'branch_code' => '123', 'branch_name' => 'ホンテン', 'type' => 'ordinary', 'number' => '7654321'];
        $this->actingAs($admin, 'admin')->put('/admin/agent-settlements/source', ['requester_code' => '123'] + $src)->assertSessionHasErrors('requester_code');
        $this->actingAs($admin, 'admin')->put('/admin/agent-settlements/source', $src)->assertSessionHasNoErrors();
        $this->assertSame('ｶﾞﾈﾂﾁ(ｶ', Setting::get('transfer_source')['requester_name']);
        $this->actingAs($admin, 'admin')->get('/admin/agent-rewards?period=2026-12')->assertSee('振込データをダウンロード');

        $res = $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/transfer', ['period' => '2026-12', 'transfer_on' => '2027-01-29']);
        $res->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="sogofurikomi-202612-20270129.txt"');
        $lines = explode("\r\n", rtrim($res->getContent(), "\r\n"));
        $this->assertCount(4, $lines);   // header, one payout (the invoice is not a transfer), trailer, end
        foreach ($lines as $l) {
            $this->assertSame(120, strlen($l));
        }
        $this->assertSame('12101234567890', substr($lines[0], 0, 14));
        $this->assertSame('0129', substr($lines[0], 54, 4));
        $this->assertSame('20001', substr($lines[1], 0, 5));
        $this->assertSame('001', substr($lines[1], 20, 3));
        $this->assertSame('11234567', substr($lines[1], 42, 8));
        $this->assertSame('ｶ)ﾘﾝｸ', rtrim(mb_convert_encoding(substr($lines[1], 50, 30), 'UTF-8', 'SJIS-win')));
        $this->assertSame('0000017030', substr($lines[1], 80, 10));
        $this->assertSame('8000001000000017030', substr($lines[2], 0, 19));
        $this->assertSame('9', $lines[3][0]);

        // transfer dates in the past are refused
        $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/transfer', ['period' => '2026-12', 'transfer_on' => '2027-01-04'])->assertSessionHasErrors('transfer_on');
        // after the bank ran the transfer: mark the payouts paid together
        $this->actingAs($this->admin, 'admin')->get('/admin/agent-rewards?period=2026-12')->assertSee('まとめて「振込済み」にする');
        $payout = AgentSettlement::where('kind', 'payout')->firstOrFail();
        $invoice = AgentSettlement::where('kind', 'invoice')->firstOrFail();
        $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/paid-bulk', ['period' => '2026-12', 'ids' => [], 'paid_on' => '2027-01-05'])->assertSessionHasErrors('ids');
        $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/paid-bulk', ['period' => '2026-12', 'ids' => [$payout->id], 'paid_on' => '2027-01-06'])->assertSessionHasErrors('paid_on');
        $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/paid-bulk', ['period' => '2026-12', 'ids' => [$payout->id, $invoice->id], 'paid_on' => '2027-01-05', 'payment_note' => '総合振込'])
            ->assertSessionHas('status', '1件の精算書を振込済みにしました（合計 ¥17,030）。');
        $this->assertSame(['paid', '2027-01-05', '総合振込'], [$payout->fresh()->status, $payout->fresh()->paid_on->format('Y-m-d'), $payout->fresh()->payment_note]);
        $this->assertSame('unpaid', $invoice->fresh()->status);   // invoices are recorded one by one when the money arrives
        $this->actingAs($this->admin, 'admin')->post('/admin/agent-settlements/paid-bulk', ['period' => '2026-12', 'ids' => [$payout->id], 'paid_on' => '2027-01-05'])->assertSessionHas('error');
    }

    public function test_agents_see_only_their_own_statements(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2027-01-05 10:00:00'));
        app(Settlements::class)->confirm('2026-12', $this->admin);
        $user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => 'x', 'email' => 'a1@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($user, 'agent')->get('/agent/rewards?period=2026-12')->assertOk()->assertSee('確定済み')->assertSee('PN-2612-0001');
        $this->actingAs($user, 'agent')->get('/agent/rewards/settlements/PN-2612-0001')->assertOk()->assertSee('¥17,030')->assertSee('2027-01-31');
        $this->actingAs($user, 'agent')->get('/agent/rewards/settlements/PN-2612-0002')->assertNotFound();
    }

    public function test_monthly_fee_is_entered_tax_inclusive_in_the_rank_master(): void
    {
        $super = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->actingAs($super, 'admin')->get('/admin/masters')->assertOk()->assertSee('月額費用（円・税込）');
        $rank = AgentRank::orderBy('sort')->firstOrFail();
        $this->actingAs($super, 'admin')->post('/admin/masters/rank', ['agent_rank_id' => $rank->id, 'effective_from' => '2027-01-01', 'join_fee' => 0,
            'monthly_fee' => 3300, 'terminal_reward' => 20000, 'continuing_percent' => '0.25', 'referral_percent' => '5'])->assertSessionHasNoErrors();
        $t = AgentRankTerm::where('agent_rank_id', $rank->id)->whereDate('effective_from', '2027-01-01')->firstOrFail();
        $this->assertSame([3300, '0.002500'], [$t->monthly_fee, (string) $t->continuing_rate]);
        $this->actingAs($this->admin, 'admin')->post('/admin/masters/rank', ['agent_rank_id' => $rank->id])->assertForbidden();   // accounting
    }

    public function test_payout_account_is_saved_encrypted_and_normalized(): void
    {
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $form = ['agent_rank_id' => $this->idle->agent_rank_id, 'business_type' => 'corp', 'company' => '代理店A-002', 'representative' => 'x',
            'email' => 'a2@example.com', 'phone' => '03-0000-0000', 'address' => '東京'];
        $this->actingAs($admin, 'admin')->put("/admin/agents/{$this->idle->id}", $form + ['bank_name' => 'みなと銀行'])->assertSessionHasErrors(['bank_branch', 'bank_number']);
        $this->actingAs($admin, 'admin')->put("/admin/agents/{$this->idle->id}", $form + ['bank_name' => 'みなと銀行', 'bank_code' => '0001', 'bank_branch' => '本店',
            'branch_code' => '001', 'bank_type' => 'ordinary', 'bank_number' => '7654321', 'bank_holder' => '山田'])->assertSessionHasErrors('bank_holder');
        $this->actingAs($admin, 'admin')->put("/admin/agents/{$this->idle->id}", $form + ['bank_name' => 'みなと銀行', 'bank_code' => '0001', 'bank_branch' => '本店',
            'branch_code' => '001', 'bank_type' => 'ordinary', 'bank_number' => '7654321', 'bank_holder' => 'ｶ)ﾘﾝｸ'])->assertSessionHasNoErrors();
        $this->assertSame('カ)リンク', $this->idle->fresh()->bank_account['holder']);
        $this->assertStringNotContainsString('7654321', (string) \DB::table('agents')->where('id', $this->idle->id)->value('bank_account'));
        $this->actingAs($admin, 'admin')->get("/admin/agents/{$this->idle->id}")->assertSee('みなと銀行 本店 普通 7654321');
        $log = AuditLog::where('action', 'agent.updated')->latest('id')->firstOrFail();
        $this->assertSame('（変更あり）', $log->after['bank_account']);
        $this->assertStringNotContainsString('7654321', json_encode([$log->before, $log->after]));
    }

    public function test_agent_sees_referred_payments_and_continuing_reward(): void
    {
        $other = $this->pay(['amount_jpy' => 500, 'currency' => 'BTC']);   // waiting for approval
        $other->forceFill(['status' => 'detected'])->save();
        $user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => 'x', 'email' => 'a1@example.com', 'password' => 'correct-horse-42']);
        $res = $this->actingAs($user, 'agent')->get('/agent/payments')->assertOk();
        // 0.001 BTC × ¥15,000,000 = ¥15,000 at 0.2% = ¥30
        $res->assertSee('¥15,000')->assertSee('0.2%')->assertSee('¥30')->assertSee('承認待ち')->assertSee('¥500')->assertSee('テスト店')
            ->assertDontSee($other->public_id)->assertDontSee('bc1qtest');
        $idle = AgentUser::create(['agent_id' => $this->idle->id, 'name' => 'y', 'email' => 'a2@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($idle, 'agent')->get('/agent/payments')->assertOk()->assertDontSee('テスト店')->assertSee('この月の取引はありません');
    }
}
