<?php

namespace Tests\Feature\Portal;

use App\Mail\FeeInvoiceMail;
use App\Models\AdminUser;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\MonthClose;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\Billing\Dunning;
use App\Services\Billing\FeeBilling;
use App\Services\Payments\PaymentMonitor;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class FeeBillingTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private const ISSUER = ['company' => '株式会社テスト運営', 'postal' => '100-0001', 'address' => '東京都千代田区1-1',
        'registration_number' => 'T1234567890123', 'bank' => 'テスト銀行 本店 普通 1234567'];

    private MerchantUser $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-20 10:00:00'));
        $this->setUpMerchant();
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'owner@example.com', 'password' => 'correct-horse-42']);
        Mail::fake();
        Http::fake(['api.coingecko.com/*' => Http::response('', 503), 'api.bitflyer.com/*' => Http::response('', 503), 'pro-api.coinmarketcap.com/*' => Http::response('', 503)]);   // rate snapshots come from the fixtures
    }

    private function completed(string $currency, string $received, array $input = []): Payment
    {
        $p = $this->pay($input + ['amount_jpy' => 10000, 'currency' => $currency]);
        $p->forceFill(['status' => 'confirmed', 'received_amount' => $received, 'confirmed_at' => now(),
            'fee_crypto' => Payment::feeFor($received, (string) $p->fee_rate, $p->amount_jpy, $p->total_jpy)])->save();

        return $p;
    }

    private function admin(string $role): AdminUser
    {
        return AdminUser::create(['name' => $role, 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    public function test_fee_is_recorded_when_the_monitor_completes_a_payment(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $sats = (int) (string) BigDecimal::of($p->crypto_amount)->withPointMovedRight(8)->toScale(0);
        Http::fake(['mempool.space/api/blocks/tip/height' => Http::response('900000'), 'mempool.space/api/address/*' => Http::response([[
            'txid' => 'a1', 'vin' => [['prevout' => ['scriptpubkey_address' => 'bc1qc', 'value' => $sats + 1]]],
            'vout' => [['scriptpubkey_address' => 'bc1qtest', 'value' => $sats]], 'status' => ['confirmed' => true, 'block_height' => 900000, 'block_time' => now()->timestamp],
        ]])]);
        $p = app(PaymentMonitor::class)->check($p, 'test');
        $this->assertSame('confirmed', $p->status);
        $this->assertTrue(BigDecimal::of($p->fee_crypto)->isEqualTo(BigDecimal::of($p->crypto_amount)->multipliedBy('0.01')));
    }

    public function test_customer_paid_fee_is_charged_on_the_price_part_only(): void
    {
        $this->assertSame('0.010000000000000000', Payment::feeFor('1', '0.01', 10000, 10000));
        // 10,000 yen + 110 yen fee paid by the customer: 1.011 units received → fee on 1 unit.
        $this->assertSame('0.010000000000000000', Payment::feeFor('1.011', '0.01', 10000, 10110));
    }

    public function test_month_close_issues_invoices_with_truncated_yen_and_tax(): void
    {
        $this->completed('BTC', '0.001');        // fee 0.00001 BTC
        $this->completed('XRP', '33.3');         // fee 0.333 XRP
        $this->completed('BTC', '0.002');        // fee 0.00002 BTC
        $this->travelTo(Carbon::parse('2027-01-01 09:00:00'));
        $this->rate('BTC', '15000000');
        $this->completed('BTC', '1');            // January: not in December's invoice
        $this->rate('BTC', '15000000');
        $this->rate('XRP', '301');

        $billing = app(FeeBilling::class);
        $close = $billing->prepare('2026-12');
        $this->assertSame('15000000.00', $close->rates['BTC']['rate']);
        $this->assertNotEmpty($billing->blockers($close));       // issuer details missing

        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => self::ISSUER]);
        $this->assertSame([], $billing->blockers($close->fresh()));
        $invoices = $billing->confirm($close->fresh(), $this->admin('accounting'));

        $this->assertCount(1, $invoices);
        $inv = $invoices[0];
        // BTC 0.00003 × 15,000,000 = 450; XRP 0.333 × 301 = 100.233 → 100. Tax 10% of 550 = 55.
        $this->assertSame(['INV-2612-0001', 550, 55, 605, '2027-01-31'], [$inv->number, $inv->subtotal_jpy, $inv->tax_jpy, $inv->total_jpy, $inv->due_on->toDateString()]);
        $this->assertSame(2, $inv->lines['BTC']['count']);
        Mail::assertSent(FeeInvoiceMail::class, fn ($m) => $m->hasTo('shop@example.com') && ! str_contains($m->render(), 'テスト銀行'));
        $this->expectException(\RuntimeException::class);
        $billing->prepare('2026-12');
    }

    public function test_admin_screens_and_roles(): void
    {
        $this->completed('BTC', '0.001');
        $this->travelTo(Carbon::parse('2027-01-01 09:00:00'));
        $this->rate('BTC', '15000000');
        $viewer = $this->admin('viewer');
        $acc = $this->admin('accounting');

        $this->actingAs($viewer, 'admin')->get('/admin/fee-invoices')->assertOk()->assertSee('2026年12月分')->assertDontSee('今のレートを取得する');
        $this->actingAs($viewer, 'admin')->post('/admin/fee-invoices/close')->assertForbidden();
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/close')->assertRedirect();
        $this->actingAs($acc, 'admin')->get('/admin/fee-invoices')->assertOk()->assertSee('¥15,000,000')->assertSee('登録番号');
        $this->assertSame('¥340.12', FeeBilling::rateText('340.1249'));
        $this->assertSame('0.000062', FeeBilling::cryptoText('0.0000620000'));
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/close/2026-12/confirm')->assertSessionHasErrors('close');
        $this->actingAs($acc, 'admin')->get('/admin/fee-invoices/issuer')->assertForbidden();

        $super = $this->admin('super');
        $this->actingAs($super, 'admin')->put('/admin/fee-invoices/issuer', ['registration_number' => '123'] + self::ISSUER)->assertSessionHasErrors('registration_number');
        $this->actingAs($super, 'admin')->put('/admin/fee-invoices/issuer', self::ISSUER)->assertRedirect('/admin/fee-invoices');
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/close/2026-12/confirm')->assertRedirect();
        $this->assertSame('confirmed', MonthClose::first()->status);

        $this->actingAs($viewer, 'admin')->get('/admin/fee-invoices/INV-2612-0001')->assertOk()->assertSee('T1234567890123')->assertDontSee('入金済にする');
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0001/paid', ['paid_on' => '2027-01-01', 'note' => 'M0001 ﾃｽﾄ'])->assertRedirect();
        $this->assertSame('paid', FeeInvoice::first()->status);
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0001/unpaid')->assertSessionHasErrors('reason');
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0001/unpaid', ['reason' => '別の入金と取り違え'])->assertRedirect();
        $this->assertSame('unpaid', FeeInvoice::first()->status);

        $this->travelTo(Carbon::parse('2027-02-05 09:00:00'));
        $this->actingAs($viewer, 'admin')->get('/admin/fee-invoices?status=overdue')->assertOk()->assertSee('INV-2612-0001')->assertSee('期限超過');

        // 取消: unpaid only, with a reason; it leaves dunning and the merchant's list.
        $this->actingAs($viewer, 'admin')->post('/admin/fee-invoices/INV-2612-0001/void', ['reason' => '免除'])->assertForbidden();
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0001/void')->assertSessionHasErrors('reason');
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0001/void', ['reason' => '初月の利用料を免除'])->assertRedirect();
        $this->assertSame('void', FeeInvoice::first()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'fee_invoice.voided', 'reason' => '初月の利用料を免除']);
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0001/void', ['reason' => '二重'])->assertStatus(409);
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0001/paid', ['paid_on' => '2027-02-01'])->assertStatus(409);
        $this->actingAs($acc, 'admin')->get('/admin/fee-invoices/INV-2612-0001')->assertOk()->assertSee('取り消した')->assertDontSee('入金済にする');
        $this->actingAs($viewer, 'admin')->get('/admin/fee-invoices?status=void')->assertOk()->assertSee('INV-2612-0001');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/fee-invoices')->assertOk()->assertDontSee('INV-2612-0001');
        $this->assertSame(0, app(Dunning::class)->run());

        // 再発行: only a voided invoice, with a reason and a due date from today; a new number for the same month.
        $old = FeeInvoice::first();
        $this->actingAs($acc, 'admin')->get('/admin/fee-invoices/INV-2612-0001')->assertSee('再発行する');
        $this->actingAs($viewer, 'admin')->get('/admin/fee-invoices/INV-2612-0001')->assertDontSee('再発行する');
        $this->actingAs($viewer, 'admin')->post('/admin/fee-invoices/INV-2612-0001/reissue', ['due_on' => '2027-02-28', 'reason' => '宛名の誤り'])->assertForbidden();
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0001/reissue', ['due_on' => '2027-02-28'])->assertSessionHasErrors('reason');
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0001/reissue', ['due_on' => '2027-02-01', 'reason' => '宛名の誤り'])->assertSessionHasErrors('due_on');
        Mail::fake();
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0001/reissue', ['due_on' => '2027-02-28', 'reason' => '宛名の誤り'])
            ->assertRedirect('/admin/fee-invoices/INV-2612-0002');
        $new = FeeInvoice::where('number', 'INV-2612-0002')->firstOrFail();
        $this->assertSame([$old->merchant_id, '2026-12', 'unpaid', $old->total_jpy, $old->id, '2027-02-28', '2027-02-05'],
            [$new->merchant_id, $new->period, $new->status, $new->total_jpy, $new->reissued_from_id, $new->due_on->toDateString(), $new->issued_on->toDateString()]);
        Mail::assertSent(FeeInvoiceMail::class, fn ($m) => $m->hasTo($this->merchant->email) && $m->invoice->is($new));
        $this->assertDatabaseHas('audit_logs', ['action' => 'fee_invoice.reissued', 'subject_id' => $new->id, 'reason' => '宛名の誤り']);
        $this->actingAs($acc, 'admin')->get('/admin/fee-invoices/INV-2612-0001')->assertSee('INV-2612-0002')->assertDontSee('再発行する');
        $this->actingAs($acc, 'admin')->get('/admin/fee-invoices/INV-2612-0002')->assertSee('INV-2612-0001')->assertSee('再発行した');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/fee-invoices')->assertSee('INV-2612-0002')->assertDontSee('INV-2612-0001');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/fee-invoices/INV-2612-0002')->assertOk()->assertSee('INV-2612-0001 の再発行');
        // once only, and not while the month has a live invoice
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0001/reissue', ['due_on' => '2027-02-28', 'reason' => '二重'])->assertSessionHasErrors('reissue');
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0002/reissue', ['due_on' => '2027-02-28', 'reason' => '二重'])->assertSessionHasErrors('reissue');
        $this->assertSame(2, FeeInvoice::count());
        // the reissued one can itself be voided and reissued
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0002/void', ['reason' => '再度の訂正'])->assertRedirect();
        $this->actingAs($acc, 'admin')->post('/admin/fee-invoices/INV-2612-0002/reissue', ['due_on' => '2027-03-10', 'reason' => '再度の訂正'])
            ->assertRedirect('/admin/fee-invoices/INV-2612-0003');
        $this->assertSame(1, FeeInvoice::where('status', 'unpaid')->count());
    }

    public function test_merchant_sees_estimate_its_invoices_and_csv_only(): void
    {
        $p = $this->completed('BTC', '0.001');
        $this->rate('BTC', '15000000');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/fee-invoices')->assertOk()
            ->assertSee('0.000011 BTC')->assertSee('≒ ¥165')->assertSee('請求書はまだありません');

        $this->travelTo(Carbon::parse('2027-01-01 09:00:00'));
        $this->rate('BTC', '15000000');
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => self::ISSUER]);
        $billing = app(FeeBilling::class);
        $billing->confirm($billing->prepare('2026-12'), $this->admin('admin'));

        $this->actingAs($this->owner, 'merchant')->get('/merchant/fee-invoices/INV-2612-0001')->assertOk()
            ->assertSee('株式会社テスト 御中')->assertSee('テスト銀行')->assertSee('M0001')->assertSee('¥165');
        $csv = $this->actingAs($this->owner, 'merchant')->get('/merchant/fee-invoices/INV-2612-0001/csv');
        $csv->assertOk();
        $this->assertStringContainsString($p->public_id, $csv->streamedContent());

        $other = Merchant::create($this->merchant->only(['business_type', 'company', 'industry', 'usage', 'representative', 'email', 'phone', 'enabled_currencies'])
            + ['code' => 'M-0002', 'store_name' => '別の店']);
        $stranger = MerchantUser::create(['merchant_id' => $other->id, 'name' => '他', 'email' => 'other@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($stranger, 'merchant')->get('/merchant/fee-invoices/INV-2612-0001')->assertNotFound();
        $this->actingAs($stranger, 'merchant')->get('/merchant/fee-invoices/INV-2612-0001/csv')->assertNotFound();
    }
}
