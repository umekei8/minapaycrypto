<?php

namespace Tests\Feature\Delivery;

use App\Models\AdminUser;
use App\Models\FeeInvoice;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Setting;
use App\Services\Billing\FeeBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/** 利用料の月次請求: month boundaries, what is billed, tiny amounts and double confirmation. */
class FeeInvoiceBoundaryTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private AdminUser $acc;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);   // rates come from the fixtures
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->setUpMerchant();   // 1 % fee
        Mail::fake();
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => ['company' => '株式会社テスト運営', 'postal' => '100-0001', 'address' => '東京都千代田区1-1',
            'registration_number' => 'T1234567890123', 'bank' => 'テスト銀行 本店 普通 1234567']]);
        $this->acc = AdminUser::create(['name' => 'acc', 'email' => 'acc@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
    }

    private function completed(string $at, string $received = '0.01', bool $live = true): Payment
    {
        $p = $this->pay(['amount_jpy' => 10000, 'currency' => 'BTC']);
        $p->forceFill(['status' => 'confirmed', 'received_amount' => $received, 'confirmed_at' => Carbon::parse($at), 'livemode' => $live,
            'fee_crypto' => Payment::feeFor($received, (string) $p->fee_rate, $p->amount_jpy, $p->total_jpy)])->save();

        return $p;
    }

    private function close(string $period): array
    {
        $this->travelTo(Carbon::parse('2027-01-02 10:00:00'));
        $this->rate('BTC', '15000000');
        $billing = app(FeeBilling::class);

        return $billing->confirm($billing->prepare($period), $this->acc);
    }

    /** 請求対象月は日本時間の1日0:00〜末日23:59:59に完了した決済で、境界の前後は別の月に入る */
    public function test_month_boundary(): void
    {
        $this->completed('2026-11-30 23:59:59');
        $this->completed('2026-12-01 00:00:00');
        $this->completed('2026-12-31 23:59:59');
        $this->completed('2027-01-01 00:00:00');
        $t = app(FeeBilling::class)->totals('2026-12');
        $this->assertSame(2, $t[$this->merchant->id]['BTC']['count']);
    }

    /** テストモードの決済は請求に含まれず、返金済みの決済は請求に含まれる */
    public function test_test_mode_is_not_billed_and_refunds_still_are(): void
    {
        $this->assertTrue((bool) Setting::get('refunds_count_for_fee_and_cashback'));
        $this->completed('2026-12-05 10:00', live: false);
        $p = $this->completed('2026-12-05 11:00');
        $owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'o', 'email' => 'o@example.com', 'password' => 'correct-horse-42']);
        Refund::create(['public_id' => 'RF-0001', 'payment_id' => $p->id, 'merchant_id' => $this->merchant->id, 'scope' => 'full', 'amount_jpy' => 10000,
            'reason' => 'customer', 'method' => 'cash', 'status' => 'done', 'created_by' => $owner->id, 'refunded_at' => now()]);
        Refund::syncPaymentStatus($p);
        $invoices = $this->close('2026-12');
        $this->assertCount(1, $invoices);
        // 0.0001 BTC × ¥15,000,000 = ¥1,500 + tax ¥150
        $this->assertSame([1, 1500, 150, 1650], [$invoices[0]->lines['BTC']['count'], $invoices[0]->subtotal_jpy, $invoices[0]->tax_jpy, $invoices[0]->total_jpy]);
    }

    /** 利用料の円換算が1円未満になる加盟店には請求書を発行しない */
    public function test_no_invoice_under_one_yen(): void
    {
        $this->completed('2026-12-05 10:00', '0.000006');   // fee 0.00000006 BTC × 15,000,000 = ¥0.9
        $this->assertSame([], $this->close('2026-12'));
        $this->assertSame(0, FeeInvoice::count());
    }

    /** 月次確定は二重に実行できず（同じ月の請求書が重複発行されない）、未終了の月は確定できない */
    public function test_confirmation_happens_once(): void
    {
        $this->completed('2026-12-05 10:00');
        $billing = app(FeeBilling::class);
        $draft = $billing->prepare('2026-12');
        $this->assertNotEmpty($billing->blockers($draft));   // December is not over on 12-10
        $this->travelTo(Carbon::parse('2027-01-02 10:00:00'));
        $this->rate('BTC', '15000000');
        $stale = $billing->prepare('2026-12');
        $copy = $stale->replicate()->setRawAttributes($stale->getAttributes(), true);
        $copy->exists = true;
        $billing->confirm($stale, $this->acc);
        try {
            $billing->confirm($copy, $this->acc);   // a second click with the page's old state
            $this->fail('confirmed twice');
        } catch (RuntimeException) {
        }
        $this->assertSame(1, FeeInvoice::count());
        $this->actingAs($this->acc, 'admin')->post('/admin/fee-invoices/close/2026-12/confirm')->assertSessionHasErrors();
        $this->assertSame(1, FeeInvoice::count());
    }

    /** 入金済の請求書を再度入金済にはできず、入金日に未来日は指定できない */
    public function test_paid_twice_and_future_dates_are_refused(): void
    {
        $this->completed('2026-12-05 10:00');
        $inv = $this->close('2026-12')[0];
        $this->actingAs($this->acc, 'admin')->post("/admin/fee-invoices/{$inv->number}/paid", ['paid_on' => '2027-01-03'])->assertSessionHasErrors('paid_on');
        $this->actingAs($this->acc, 'admin')->post("/admin/fee-invoices/{$inv->number}/paid", ['paid_on' => '2027-01-02'])->assertRedirect();
        $this->actingAs($this->acc, 'admin')->post("/admin/fee-invoices/{$inv->number}/paid", ['paid_on' => '2027-01-02'])->assertStatus(409);
        $this->assertSame(['paid', '2027-01-02'], [$inv->fresh()->status, $inv->fresh()->paid_on->toDateString()]);
    }
}
