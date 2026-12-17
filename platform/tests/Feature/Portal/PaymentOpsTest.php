<?php

namespace Tests\Feature\Portal;

use App\Mail\PaymentAlertMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\MerchantUser;
use App\Services\Payments\Alerts;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class PaymentOpsTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->setUpMerchant();
    }

    private function admin(string $role = 'admin'): AdminUser
    {
        return AdminUser::create(['name' => $role, 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    public function test_manual_completion_needs_a_reason_and_money_received(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $admin = $this->admin();
        // nothing received: not completable
        $this->actingAs($admin, 'admin')->get('/admin/payments/'.$p->public_id)->assertOk()->assertDontSee('手動で完了にする理由');
        $this->actingAs($admin, 'admin')->post('/admin/payments/'.$p->public_id.'/complete', ['reason' => 'x'])->assertSessionHasErrors('complete');

        $half = (string) BigDecimal::of($p->crypto_amount)->dividedBy(2, 8, RoundingMode::Down);
        $p->forceFill(['status' => 'underpaid', 'received_amount' => $half])->save();
        $viewer = $this->admin('viewer');
        $this->actingAs($viewer, 'admin')->post('/admin/payments/'.$p->public_id.'/complete', ['reason' => 'x'])->assertForbidden();
        $this->actingAs($admin, 'admin')->get('/admin/payments/'.$p->public_id)->assertOk()->assertSee('手動で完了にする理由');
        $this->actingAs($admin, 'admin')->post('/admin/payments/'.$p->public_id.'/complete')->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'admin')->post('/admin/payments/'.$p->public_id.'/complete', ['reason' => '不足分は店頭で現金精算'])->assertSessionHas('status');
        $p->refresh();
        $this->assertSame('confirmed', $p->status);
        $this->assertNotNull($p->confirmed_at);
        $this->assertTrue(BigDecimal::of($p->fee_crypto)->isPositive());   // charged on what was received
        $this->assertSame('admin', $p->statusLogs()->latest('id')->value('source'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.completed_manually', 'reason' => '不足分は店頭で現金精算']);
        $this->actingAs($admin, 'admin')->get('/admin/payments/'.$p->public_id)->assertSee('手動で完了にした')->assertSee('運営');
        $this->actingAs($admin, 'admin')->post('/admin/payments/'.$p->public_id.'/complete', ['reason' => 'again'])->assertSessionHasErrors('complete');
    }

    public function test_memos_are_separate_for_operator_and_merchant(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->put('/admin/payments/'.$p->public_id.'/memo', ['memo' => '社内メモ：要フォロー'])->assertSessionHas('status');
        $owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'o', 'email' => 'owner@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($owner, 'merchant')->put('/merchant/payments/'.$p->public_id.'/memo', ['memo' => '店のメモ'])->assertSessionHas('status');
        $this->actingAs($owner, 'merchant')->get('/merchant/payments/'.$p->public_id)->assertOk()->assertSee('店のメモ')->assertDontSee('社内メモ');
        $this->actingAs($admin, 'admin')->get('/admin/payments/'.$p->public_id)->assertSee('社内メモ：要フォロー')->assertDontSee('店のメモ');
    }

    public function test_owner_sets_notification_mail(): void
    {
        $owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'o', 'email' => 'owner@example.com', 'password' => 'correct-horse-42']);
        $staff = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 's', 'email' => 'staff@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $this->actingAs($owner, 'merchant')->get('/merchant/settings')->assertOk()->assertSee('通知メールの送信先')->assertSee('完了・アラートのみ');
        $this->actingAs($staff, 'merchant')->put('/merchant/settings/notifications', ['notify_level' => 'all'])->assertForbidden();
        $this->actingAs($owner, 'merchant')->put('/merchant/settings/notifications', ['notify_email' => 'not-mail', 'notify_level' => 'all'])->assertSessionHasErrors('notify_email');
        $this->actingAs($owner, 'merchant')->put('/merchant/settings/notifications', ['notify_email' => 'x@example.com', 'notify_level' => 'nope'])->assertSessionHasErrors('notify_level');
        $this->actingAs($owner, 'merchant')->put('/merchant/settings/notifications', ['notify_email' => 'acct@example.com', 'notify_level' => 'all'])->assertSessionHas('status');
        $this->merchant->refresh();
        $this->assertSame(['acct@example.com', 'all'], [$this->merchant->notify_email, $this->merchant->notify_level]);
        $log = AuditLog::where('action', 'merchant.notifications_updated')->sole();
        $this->assertStringNotContainsString('acct@example.com', json_encode([$log->before, $log->after]));
        // alerts follow the notification address too
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        app(Alerts::class)->raise('underpaid', $p, 'test');
        Mail::assertSent(PaymentAlertMail::class, fn ($m) => $m->hasTo('acct@example.com'));
    }

    public function test_csv_and_filters(): void
    {
        $agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::first()->id, 'business_type' => 'corp', 'company' => '代理', 'representative' => 'x', 'email' => 'ag@example.com', 'phone' => '0']);
        $this->merchant->update(['agent_id' => $agent->id]);
        $btc = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $xrp = $this->pay(['amount_jpy' => 3000, 'currency' => 'XRP']);
        $admin = $this->admin('viewer');   // read-only staff may export

        $this->actingAs($admin, 'admin')->get('/admin/payments?agent=A-001')->assertOk()->assertSee($btc->public_id);
        $this->actingAs($admin, 'admin')->get('/admin/payments?agent=A-999')->assertOk()->assertDontSee($btc->public_id);
        $this->actingAs($admin, 'admin')->get('/admin/payments?mode=security')->assertOk()->assertDontSee($btc->public_id);
        $res = $this->actingAs($admin, 'admin')->get('/admin/payments.csv?currency=BTC');
        $res->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF決済ID", $csv);
        $this->assertStringContainsString($btc->public_id, $csv);
        $this->assertStringContainsString('A-001', $csv);
        $this->assertStringNotContainsString($xrp->public_id, $csv);
        $this->assertStringNotContainsString('bc1qtest', $csv);   // no receiving addresses
        $this->assertDatabaseHas('audit_logs', ['action' => 'payments.exported']);

        // an order number typed by a merchant or a shop system must not run as a spreadsheet formula
        $btc->forceFill(['order_id' => '=HYPERLINK("x")'])->save();
        $this->assertStringContainsString("\"'=HYPERLINK(\"\"x\"\")\"", $this->actingAs($admin, 'admin')->get('/admin/payments.csv?currency=BTC')->streamedContent());

        $owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'o', 'email' => 'owner@example.com', 'password' => 'correct-horse-42']);
        $m = $this->actingAs($owner, 'merchant')->get('/merchant/payments.csv')->streamedContent();
        $this->assertStringContainsString($xrp->public_id, $m);
        $this->assertStringNotContainsString('加盟店コード', $m);

        $btc->forceFill(['status' => 'confirmed', 'received_amount' => $btc->crypto_amount, 'confirmed_at' => now()])->save();
        $agentUser = AgentUser::create(['agent_id' => $agent->id, 'name' => 'a', 'email' => 'agu@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($agentUser, 'agent')->get('/agent/payments')->assertOk()->assertSee('CSVダウンロード');
        $a = $this->actingAs($agentUser, 'agent')->get('/agent/payments.csv')->streamedContent();
        $this->assertStringContainsString('M-0001', $a);
        $rows = array_map('str_getcsv', array_filter(explode("\n", trim(preg_replace('/^\xEF\xBB\xBF/', '', $a)))));
        $head = array_shift($rows);
        $line = collect($rows)->map(fn ($r) => array_combine($head, $r))->firstWhere('通貨', 'BTC');
        $this->assertNotNull($line, 'the confirmed payment of the referred merchant is in the agent CSV');
        $this->assertSame(['M-0001', '5000', rtrim(rtrim((string) $btc->crypto_amount, '0'), '.'), '完了'],
            [$line['加盟店コード'], $line['決済額（円）'], $line['受取数量'], $line['状態']]);
    }
}
