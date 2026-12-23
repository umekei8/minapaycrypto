<?php

namespace Tests\Feature\Portal;

use App\Mail\BusinessCardOrderMail;
use App\Mail\OrderRefundMail;
use App\Mail\TerminalOrderMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\BusinessCardOrder;
use App\Models\MailLog;
use App\Models\TerminalOrder;
use App\Services\Billing\FeeBilling;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Paid, then canceled orders owe the agent a refund: 要返金 → 返金済, mailed to the operator and shown to the agent. */
class OrderRefundTest extends TestCase
{
    use RefreshDatabase;

    private Agent $agent;

    private AgentUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->seed(MasterSeeder::class);
        $this->agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::orderBy('sort')->value('id'), 'business_type' => 'corp',
            'company' => '株式会社リンク', 'representative' => '佐藤', 'email' => 'agent@example.com', 'phone' => '03-2222-3333',
            'postal_code' => '150-0001', 'address' => '東京都渋谷区1-1']);
        $this->user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => '佐藤 一郎', 'email' => 'sato@example.com', 'password' => 'correct-horse-42']);
    }

    private function admin(string $role = 'admin'): AdminUser
    {
        return AdminUser::create(['name' => $role, 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    private function card(array $over = []): BusinessCardOrder
    {
        return BusinessCardOrder::create($over + ['number' => BusinessCardOrder::nextNumber(), 'agent_id' => $this->agent->id, 'quantity' => 4,
            'unit_price_jpy' => 1100, 'subtotal_jpy' => 4400, 'shipping_jpy' => 480, 'total_jpy' => 4880, 'tax_jpy' => 443,
            'card' => ['name_ja' => '山田 太郎'], 'ship_to' => ['name' => 'x', 'postal' => '100-0001', 'address' => '東京都', 'phone' => '0'],
            'payee' => ['company' => 'x', 'postal' => '', 'address' => '', 'registration_number' => '', 'bank' => 'x'], 'due_on' => '2026-12-17']);
    }

    private function terminalOrder(array $over = []): TerminalOrder
    {
        return TerminalOrder::create($over + ['number' => TerminalOrder::nextNumber(), 'agent_id' => $this->agent->id, 'quantity' => 2, 'lines' => [], 'taxes' => [],
            'subtotal_jpy' => 120000, 'tax_jpy' => 12000, 'total_jpy' => 132000, 'ship_to' => ['name' => 'x', 'postal' => '1', 'address' => 'x', 'phone' => '0'],
            'issuer' => app(FeeBilling::class)->issuer(), 'issued_on' => '2026-12-10', 'due_on' => '2026-12-17']);
    }

    public function test_a_paid_business_card_order_canceled_by_the_agent_waits_for_its_refund(): void
    {
        Mail::fake();
        $o = $this->card(['status' => 'paid', 'paid_on' => '2026-12-10']);
        $this->actingAs($this->user, 'agent')->post("/agent/business-cards/{$o->number}/cancel")
            ->assertSessionHas('status', 'ご注文をキャンセルしました。ご入金済みの代金は、運営からお振込みで返金します。');
        $o->refresh();
        $this->assertSame(['canceled', 'pending', 4880, '2026-12-10'], [$o->status, $o->refund_status, $o->refund_amount_jpy, $o->paid_on->toDateString()]);
        Mail::assertSent(OrderRefundMail::class, function ($m) use ($o) {
            $html = $m->render();

            return $m->hasTo('card@minapay-crypto.com') && $m->variant() === 'card' && str_contains($html, $o->number) && str_contains($html, '¥4,880')
                && str_contains($html, '/admin/business-card-orders/'.$o->number) && str_contains($m->envelope()->subject, '要返金');
        });
        Mail::assertSent(BusinessCardOrderMail::class, fn ($m) => $m->kind === 'canceled' && str_contains($m->render(), '運営からお振込みで返金します'));

        // the agent sees the refund under way
        $this->actingAs($this->user, 'agent')->get("/agent/business-cards/{$o->number}")->assertOk()->assertSee('返金手続き中')->assertSee('¥4,880');
        $this->actingAs($this->user, 'agent')->get("/agent/business-cards/{$o->number}")->assertOk()->assertSee('お支払いは不要です')->assertDontSee('お振込名義');
        $this->actingAs($this->user, 'agent')->get('/agent/business-cards')->assertOk()->assertSee('返金手続き中');

        // the operator finds it under 要返金
        $other = $this->card();
        $acc = $this->admin('accounting');
        $this->actingAs($acc, 'admin')->get('/admin/business-card-orders?status=refund')->assertOk()->assertSee($o->number)->assertDontSee($other->number)->assertSee('要返金');
        $url = "/admin/business-card-orders/{$o->number}";
        $this->actingAs($acc, 'admin')->get($url)->assertOk()->assertSee('要返金')->assertSee('返金の記録')->assertSee('返金済にする');

        // only roles that record payments may record the refund
        $this->actingAs($this->admin('viewer'), 'admin')->get($url)->assertOk()->assertDontSee('返金の記録');
        $this->actingAs($this->admin('viewer2'), 'admin')->post("{$url}/refunded", ['refunded_on' => '2026-12-10'])->assertForbidden();
        $this->actingAs($acc, 'admin')->post("{$url}/refunded", ['refunded_on' => '2026-12-11'])->assertSessionHasErrors('refunded_on');   // not in the future
        $this->actingAs($acc, 'admin')->post("{$url}/refunded", ['refunded_on' => '2026-12-10', 'note' => '三菱UFJ 振込'])->assertSessionHas('status');
        $o->refresh();
        $this->assertSame(['refunded', '2026-12-10', '三菱UFJ 振込'], [$o->refund_status, $o->refunded_on->toDateString(), $o->refund_note]);
        $log = AuditLog::where('action', 'business_card_order.refunded')->where('subject_id', $o->id)->firstOrFail();
        $this->assertSame(['refunded', '2026-12-10', 4880], [$log->after['refund_status'], $log->after['refunded_on'], $log->after['refund_amount_jpy']]);
        $this->actingAs($acc, 'admin')->post("{$url}/refunded", ['refunded_on' => '2026-12-10'])->assertSessionHas('error');   // only once

        $this->actingAs($this->user, 'agent')->get("/agent/business-cards/{$o->number}")->assertOk()->assertSee('返金済（2026-12-10）');
        $this->actingAs($acc, 'admin')->get($url)->assertOk()->assertSee('返金済：2026-12-10')->assertSee('返金済にする');   // history line
        $this->actingAs($acc, 'admin')->get('/admin/business-card-orders?status=refund')->assertOk()->assertDontSee($o->number);
    }

    public function test_an_unpaid_cancellation_owes_nothing_and_the_admin_cancel_of_a_paid_card_order_also_waits_for_a_refund(): void
    {
        Mail::fake();
        $unpaid = $this->card();
        $this->actingAs($this->user, 'agent')->post("/agent/business-cards/{$unpaid->number}/cancel")->assertSessionHas('status', 'ご注文をキャンセルしました。');
        $this->assertNull($unpaid->fresh()->refund_status);
        Mail::assertNotSent(OrderRefundMail::class);

        $paid = $this->card(['status' => 'paid', 'paid_on' => '2026-12-09']);
        $this->actingAs($this->admin(), 'admin')->post("/admin/business-card-orders/{$paid->number}/cancel", ['reason' => '代理店の依頼'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, '要返金') && str_contains($s, 'card@minapay-crypto.com'));
        $this->assertSame('pending', $paid->fresh()->refund_status);
        Mail::assertSent(OrderRefundMail::class, 1);
    }

    public function test_an_admin_cancel_of_a_paid_terminal_order_waits_for_a_refund(): void
    {
        Mail::fake();
        config(['operator.refund_notice_email' => 'refunds@example.net']);
        $o = $this->terminalOrder(['status' => 'paid', 'paid_on' => '2026-12-10']);
        $admin = $this->admin();
        $url = "/admin/terminal-orders/{$o->number}";
        $this->actingAs($admin, 'admin')->post("{$url}/cancel", ['reason' => '在庫切れ'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, '要返金') && str_contains($s, 'refunds@example.net'));
        $o->refresh();
        $this->assertSame(['canceled', 'pending', 132000], [$o->status, $o->refund_status, $o->refund_amount_jpy]);
        Mail::assertSent(OrderRefundMail::class, fn ($m) => $m->hasTo('refunds@example.net') && $m->variant() === 'terminal'
            && str_contains($m->render(), '¥132,000') && str_contains($m->render(), '在庫切れ'));
        Mail::assertSent(TerminalOrderMail::class, fn ($m) => $m->kind === 'canceled');

        $this->actingAs($admin, 'admin')->get('/admin/terminal-orders')->assertOk()->assertSee('要返金');
        $this->actingAs($admin, 'admin')->get('/admin/terminal-orders?status=refund')->assertOk()->assertSee($o->number);
        $this->actingAs($this->user, 'agent')->get("/agent/orders/{$o->number}")->assertOk()->assertSee('返金手続き中');
        // the canceled order's invoice is void: stamped, without the bank account
        $this->assertNotSame('', (string) $o->issuer['bank']);
        $this->actingAs($this->user, 'agent')->get("/agent/orders/{$o->number}")->assertOk()->assertSee('取消（無効）')->assertSee('この請求書は無効です')
            ->assertDontSee($o->issuer['bank'])->assertDontSee('ご入金の確認後、出荷する端末の番号をお知らせします')->assertSee('キャンセル済みのご注文のため');
        $unpaid = $this->terminalOrder();
        $this->actingAs($this->user, 'agent')->post("/agent/orders/{$unpaid->number}/cancel")->assertSessionHas('status');
        $this->actingAs($this->user, 'agent')->get("/agent/orders/{$unpaid->number}")->assertOk()->assertSee('お支払いは不要です')->assertSee('取消（無効）')
            ->assertDontSee($unpaid->issuer['bank']);
        $this->actingAs($this->user, 'agent')->get('/agent/orders/'.$this->terminalOrder()->number)->assertOk()->assertDontSee('取消（無効）')->assertSee('お振込先');
        $this->actingAs($this->user, 'agent')->get('/agent/orders')->assertOk()->assertSee('返金手続き中');

        $this->actingAs($this->admin('accounting'), 'admin')->post("{$url}/refunded", ['refunded_on' => '2026-12-10'])->assertSessionHas('status');
        $this->assertSame('refunded', $o->fresh()->refund_status);
        $this->assertTrue(AuditLog::where('action', 'terminal_order.refunded')->where('subject_id', $o->id)->exists());
        $this->actingAs($this->user, 'agent')->get("/agent/orders/{$o->number}")->assertOk()->assertSee('返金済（2026-12-10）');

        // the support address is the default
        $this->assertSame(config('operator.support_email'), (string) env('REFUND_NOTICE_EMAIL', env('SUPPORT_EMAIL', 'support@minapay-crypto.com')));
        $this->assertArrayHasKey('OrderRefundMail', MailLog::KINDS);
    }
}
