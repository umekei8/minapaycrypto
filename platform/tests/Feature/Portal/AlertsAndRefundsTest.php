<?php

namespace Tests\Feature\Portal;

use App\Mail\PaymentAlertMail;
use App\Models\AdminUser;
use App\Models\Currency;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\PaymentAlert;
use App\Models\Refund;
use App\Models\WebhookEvent;
use App\Services\Payments\Alerts;
use App\Services\Payments\PaymentMonitor;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class AlertsAndRefundsTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $owner;

    private mixed $btcTxs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMerchant();
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'owner@example.com', 'password' => 'correct-horse-42']);
        Mail::fake();
        Http::fake([
            'mempool.space/api/blocks/tip/height' => fn () => Http::response('900000'),
            'mempool.space/api/address/*' => fn () => is_int($this->btcTxs) ? Http::response('', $this->btcTxs) : Http::response($this->btcTxs),
        ]);
    }

    private function sats(Payment $p): int
    {
        return (int) (string) BigDecimal::of($p->crypto_amount)->withPointMovedRight(8)->toScale(0);
    }

    private function tx(string $id, int $sats, bool $confirmed = true): array
    {
        return ['txid' => $id, 'vin' => [['prevout' => ['scriptpubkey_address' => 'bc1qcustomer', 'value' => $sats + 9000]]],
            'vout' => [['scriptpubkey_address' => 'bc1qtest', 'value' => $sats]],
            'status' => $confirmed ? ['confirmed' => true, 'block_height' => 900000, 'block_time' => now()->timestamp] : ['confirmed' => false]];
    }

    private function check(Payment $p): Payment
    {
        return app(PaymentMonitor::class)->check($p->fresh(), 'test');
    }

    public function test_underpaid_alert_is_mailed_once_and_resolves_when_completed(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->btcTxs = [$this->tx('short', $this->sats($p) - 1000)];
        $this->assertSame('underpaid', $this->check($p)->status);
        $this->check($p);
        $this->assertSame(1, PaymentAlert::where('type', 'underpaid')->count());
        Mail::assertSent(PaymentAlertMail::class, 1);
        Mail::assertSent(PaymentAlertMail::class, fn ($m) => $m->hasTo('shop@example.com') && ! str_contains($m->render(), 'bc1qtest'));

        $this->btcTxs = [$this->tx('short', $this->sats($p) - 1000), $this->tx('rest', 1000)];
        $this->assertSame('confirmed', $this->check($p)->status);
        $this->assertSame('resolved', PaymentAlert::first()->status);
    }

    public function test_overpaid_and_expired_with_short_amount_raise_alerts(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->btcTxs = [$this->tx('more', $this->sats($p) + 5000)];
        $this->assertSame('overpaid', $this->check($p)->status);
        $this->assertSame(['overpaid'], PaymentAlert::pluck('type')->all());

        $this->rate('BTC', '15000001');
        $q = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->btcTxs = [$this->tx('short2', $this->sats($q) - 2000)];
        $this->check($q);
        $this->travel(16)->minutes();
        $q = $this->check($q);
        $this->assertSame('expired', $q->status);
        $this->assertNotNull($q->late_check_until);
        $this->assertSame(1, PaymentAlert::where('payment_id', $q->id)->where('type', 'underpaid')->open()->count());
    }

    public function test_late_payment_is_recorded_only_when_it_can_belong_to_nothing_else(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->btcTxs = [];
        $this->travel(16)->minutes();
        $p = $this->check($p);
        $this->assertSame('expired', $p->status);

        // Another open payment asks the same amount: the transfer is not ours to claim.
        $this->rate('BTC', '15000000');
        $other = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $other->forceFill(['crypto_amount' => $p->crypto_amount])->save();
        $this->btcTxs = [$this->tx('late', $this->sats($p))];
        app(PaymentMonitor::class)->checkLate($p->fresh());
        $this->assertSame(0, $p->transactions()->count());

        $other->forceFill(['status' => 'canceled'])->save();
        $p = app(PaymentMonitor::class)->checkLate($p->fresh());
        $this->assertSame('expired', $p->fresh()->status);
        $this->assertSame(['late'], $p->transactions()->pluck('status')->all());
        $this->assertSame(1, PaymentAlert::where('type', 'late_payment')->count());
        $late = WebhookEvent::where('payment_id', $p->id)->where('type', 'payment.late_received')->sole();
        $this->assertSame(['expired', 'late'], [$late->body()['data']['object']['status'] ?? null, $late->body()['data']['object']['transactions'][0]['status'] ?? null]);

        // After the watch window nothing more happens.
        $this->travel(25)->hours();
        $this->btcTxs = [$this->tx('late', $this->sats($p)), $this->tx('late2', $this->sats($p))];
        app(PaymentMonitor::class)->checkLate($p->fresh());
        $this->assertSame(1, $p->transactions()->count());
        $this->assertSame(1, WebhookEvent::where('type', 'payment.late_received')->count());
    }

    public function test_delay_alert_after_the_currency_alert_time(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->btcTxs = [$this->tx('slow', $this->sats($p), false)];
        $this->assertSame('detected', $this->check($p)->status);
        $this->assertSame(0, app(Alerts::class)->scanDelays());
        $limit = (int) Currency::where('code', 'BTC')->value('delay_alert_minutes');
        $this->travel($limit + 1)->minutes();
        $this->assertSame(1, app(Alerts::class)->scanDelays());
        app(Alerts::class)->scanDelays();
        $this->assertSame(1, PaymentAlert::where('type', 'delay')->count());

        // staff closed it: the next scans do not raise (and mail) it again
        PaymentAlert::where('type', 'delay')->update(['status' => 'resolved', 'resolved_at' => now(), 'resolution' => '確認済み']);
        $this->travel(10)->minutes();
        $this->assertSame(0, app(Alerts::class)->scanDelays());
        $this->assertSame(1, PaymentAlert::where('type', 'delay')->count());
    }

    public function test_delay_after_an_underpayment_counts_from_the_top_up(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $half = intdiv($this->sats($p), 2);
        $this->btcTxs = [$this->tx('part-1', $half, false)];
        $this->assertSame('underpaid', $this->check($p)->status);
        $limit = (int) Currency::where('code', 'BTC')->value('delay_alert_minutes');
        $this->travel(10)->minutes();
        $this->btcTxs = [$this->tx('part-1', $half, false), $this->tx('part-2', $this->sats($p) - $half, false)];
        $p = $this->check($p->fresh());
        $this->assertSame('detected', $p->status);
        $this->travel($limit - 5)->minutes();   // over the limit since the first transfer, not since the top-up
        $this->assertSame(0, app(Alerts::class)->scanDelays());
        $this->travel(10)->minutes();
        $this->assertSame(1, app(Alerts::class)->scanDelays());
    }

    public function test_monitor_error_after_the_grace_time_and_auto_recovery(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->btcTxs = 503;
        $this->check($p);
        $this->assertSame(0, PaymentAlert::count());
        $this->travel(Alerts::MONITOR_GRACE + 10)->seconds();
        $this->check($p);
        $this->assertSame(['monitor_error'], PaymentAlert::open()->pluck('type')->all());
        Mail::assertNothingSent();

        $this->btcTxs = [];
        $this->check($p);
        $this->assertSame('自動復旧', PaymentAlert::first()->resolution);
    }

    public function test_merchant_sees_its_alerts_but_not_monitor_errors(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        app(Alerts::class)->raise('overpaid', $p, '超過の説明');
        app(Alerts::class)->raise('monitor_error', null, '監視の説明', 'BTC');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/payments')->assertOk()->assertSee('超過の説明')->assertDontSee('監視の説明');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/payments/'.$p->public_id)->assertOk()->assertSee('過剰入金');

        // 確認済みにする: gone from the merchant's lists, still open for the operator
        $a = PaymentAlert::where('type', 'overpaid')->firstOrFail();
        $this->actingAs($this->owner, 'merchant')->get('/merchant')->assertSee('確認済みにする');
        $this->actingAs($this->owner, 'merchant')->post('/merchant/alerts/ack', ['ids' => [$a->id]])->assertSessionHas('status');
        $this->actingAs($this->owner, 'merchant')->get('/merchant')->assertDontSee('超過の説明');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/payments')->assertDontSee('超過の説明');
        $this->assertSame('open', $a->fresh()->status);
        $this->assertNotNull($a->fresh()->merchant_ack_at);
    }

    public function test_admin_alert_list_and_resolution_by_role(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $a = app(Alerts::class)->raise('delay', $p, '遅延の説明');
        $viewer = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->actingAs($viewer, 'admin')->get('/admin/alerts')->assertOk()->assertSee('遅延の説明')->assertDontSee('対応済にする');
        $this->actingAs($viewer, 'admin')->post("/admin/alerts/{$a->id}/resolve", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($admin, 'admin')->post("/admin/alerts/{$a->id}/resolve")->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'admin')->post("/admin/alerts/{$a->id}/resolve", ['reason' => '加盟店に連絡済み'])->assertRedirect();
        $this->assertSame(['resolved', '加盟店に連絡済み'], [$a->fresh()->status, $a->fresh()->resolution]);
        $this->actingAs($admin, 'admin')->get('/admin/alerts')->assertOk()->assertDontSee('遅延の説明');
        $this->actingAs($admin, 'admin')->get('/admin/alerts?tab=resolved')->assertOk()->assertSee('加盟店に連絡済み');
    }

    private function confirmedPayment(): Payment
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->btcTxs = [$this->tx('paid', $this->sats($p))];

        return $this->check($p);
    }

    public function test_refund_record_lifecycle_and_payment_refund_status(): void
    {
        $p = $this->confirmedPayment();
        $this->actingAs($this->owner, 'merchant')->get("/merchant/payments/{$p->public_id}/refunds/create")->assertOk()
            ->assertSee('bc1qcustomer');
        $base = ['scope' => 'partial', 'amount_jpy' => 2000, 'reason' => 'customer', 'method' => 'crypto_same', 'currency' => 'BTC',
            'crypto_amount' => '0.0001', 'to_address' => 'not-an-address', 'status' => 'done', 'refunded_at' => now()->toDateString()];
        $this->actingAs($this->owner, 'merchant')->post("/merchant/payments/{$p->public_id}/refunds", $base)->assertSessionHasErrors('to_address');

        $base['to_address'] = 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq';
        $this->actingAs($this->owner, 'merchant')->post("/merchant/payments/{$p->public_id}/refunds", $base)->assertRedirect('/merchant/refunds/RF-0001');
        $this->assertSame('partial', $p->fresh()->refund_status);

        $this->actingAs($this->owner, 'merchant')->post("/merchant/payments/{$p->public_id}/refunds",
            ['scope' => 'partial', 'amount_jpy' => 3000, 'reason' => 'customer', 'method' => 'cash', 'status' => 'done'])->assertRedirect('/merchant/refunds/RF-0002');
        $this->assertSame('full', $p->fresh()->refund_status);
        $this->assertNull(Refund::where('public_id', 'RF-0002')->value('currency'));

        $this->actingAs($this->owner, 'merchant')->put('/merchant/refunds/RF-0002', ['scope' => 'partial', 'amount_jpy' => 2500, 'reason' => 'customer',
            'method' => 'cash', 'status' => 'done', 'memo' => '金額訂正'])->assertRedirect();
        $this->assertSame('partial', $p->fresh()->refund_status);

        $this->actingAs($this->owner, 'merchant')->post('/merchant/refunds/RF-0001/cancel')->assertSessionHasErrors('reason');
        $this->actingAs($this->owner, 'merchant')->post('/merchant/refunds/RF-0001/cancel', ['reason' => '入力ミス'])->assertRedirect();
        $this->assertSame('canceled', Refund::where('public_id', 'RF-0001')->value('status'));
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds/RF-0001')->assertOk()
            ->assertSee('入力ミス')->assertSee('返金を記録')->assertSee('記録を取消')->assertDontSee('>編集<', false);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds/RF-0001/edit')->assertStatus(409);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds/RF-0002')->assertOk()->assertSee('金額訂正')->assertSee('記録を編集（返金額・メモ）');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds')->assertOk()->assertSee('RF-0001')->assertSee('RF-0002');

        $viewer = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->get('/admin/refunds?merchant=M-0001')->assertOk()->assertSee('RF-0002');
        $this->actingAs($viewer, 'admin')->get('/admin/refunds/RF-0002')->assertOk()->assertSee('閲覧のみ')->assertDontSee('記録を取消');
    }

    public function test_refunds_need_received_money_an_owner_and_the_own_merchant(): void
    {
        $open = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->actingAs($this->owner, 'merchant')->get("/merchant/payments/{$open->public_id}/refunds/create")->assertStatus(409);

        $p = $this->confirmedPayment();
        $staff = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '佐藤', 'email' => 'staff@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $this->actingAs($staff, 'merchant')->get("/merchant/payments/{$p->public_id}")->assertOk()->assertDontSee('refunds/create');
        $this->actingAs($staff, 'merchant')->get("/merchant/payments/{$p->public_id}/refunds/create")->assertForbidden();
        $this->actingAs($this->owner, 'merchant')->get("/merchant/payments/{$p->public_id}")->assertOk()->assertSee('refunds/create');

        $r = Refund::create(['public_id' => 'RF-0001', 'payment_id' => $p->id, 'merchant_id' => $this->merchant->id, 'scope' => 'full',
            'amount_jpy' => 5000, 'reason' => 'customer', 'method' => 'cash', 'status' => 'done', 'created_by' => $this->owner->id]);
        $this->actingAs($staff, 'merchant')->get('/merchant/refunds/RF-0001')->assertOk()->assertDontSee('記録を取消');
        $this->actingAs($staff, 'merchant')->post('/merchant/refunds/RF-0001/cancel', ['reason' => 'x'])->assertForbidden();

        $other = Merchant::create($this->merchant->only(['business_type', 'company', 'industry', 'usage', 'representative', 'email', 'phone', 'enabled_currencies'])
            + ['code' => 'M-0002', 'store_name' => '別の店']);
        $stranger = MerchantUser::create(['merchant_id' => $other->id, 'name' => '他', 'email' => 'other@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($stranger, 'merchant')->get('/merchant/refunds/RF-0001')->assertNotFound();
        $this->actingAs($stranger, 'merchant')->get('/merchant/refunds')->assertOk()->assertDontSee('RF-0001');
        $this->assertSame($r->id, Refund::first()->id);
    }

    public function test_refund_list_kpis_filters_csv_and_paper(): void
    {
        $p = $this->confirmedPayment();
        $addr = 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq';
        Refund::create(['public_id' => 'RF-0001', 'payment_id' => $p->id, 'merchant_id' => $this->merchant->id, 'scope' => 'partial', 'amount_jpy' => 1000,
            'reason' => 'customer', 'method' => 'crypto_same', 'currency' => 'BTC', 'crypto_amount' => '0.0001', 'to_address' => $addr,
            'status' => 'done', 'refunded_at' => now(), 'created_by' => $this->owner->id]);
        Refund::create(['public_id' => 'RF-0002', 'payment_id' => $p->id, 'merchant_id' => $this->merchant->id, 'scope' => 'partial', 'amount_jpy' => 500,
            'reason' => 'customer', 'method' => 'cash', 'status' => 'pending', 'memo' => '=HYPERLINK("x")', 'created_by' => $this->owner->id]);

        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds')->assertOk()->assertSee('1,500')->assertSee('RF-0002');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds?method=cash')->assertOk()->assertSee('RF-0002')->assertDontSee('RF-0001');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds?from='.now()->addDay()->toDateString())->assertOk()->assertDontSee('RF-0002');

        $csv = $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds.csv')->assertOk()->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}", $csv);
        $this->assertStringContainsString('RF-0001', $csv);
        $this->assertStringNotContainsString($addr, $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);

        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds/RF-0001/paper')->assertOk()->assertSee('返金控え')->assertSee($addr);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds/RF-0001')->assertOk()->assertSee('/merchant/refunds/RF-0001/paper');

        $other = Merchant::create($this->merchant->only(['business_type', 'company', 'industry', 'usage', 'representative', 'email', 'phone', 'enabled_currencies'])
            + ['code' => 'M-0002', 'store_name' => '別の店']);
        $stranger = MerchantUser::create(['merchant_id' => $other->id, 'name' => '他', 'email' => 'other@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($stranger, 'merchant')->get('/merchant/refunds/RF-0001/paper')->assertNotFound();
        $this->assertStringNotContainsString('RF-0001', $this->actingAs($stranger, 'merchant')->get('/merchant/refunds.csv')->streamedContent());

        $viewer = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->get('/admin/refunds')->assertOk()->assertSee('M-0001');
        $csv = $this->actingAs($viewer, 'admin')->get('/admin/refunds.csv?merchant=M-0001')->assertOk()->streamedContent();
        $this->assertStringContainsString('M-0001', $csv);
        $this->assertStringNotContainsString($addr, $csv);
        $this->assertDatabaseHas('audit_logs', ['action' => 'refunds.exported']);
    }
}
