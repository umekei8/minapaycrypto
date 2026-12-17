<?php

namespace Tests\Feature\Delivery;

use App\Mail\CashbackMail;
use App\Models\AdminUser;
use App\Models\Merchant;
use App\Models\MerchantCashback;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Setting;
use App\Services\Billing\Cashbacks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/** Merchant cashback: tiers per n-th payment, truncation, month boundaries, carry-over and payout. */
class CashbackCalculationTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);   // hermetic: no chain, rate or webhook calls
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00'));
        $this->setUpMerchant();
        Mail::fake();
        $this->admin = AdminUser::create(['name' => 'k', 'email' => 'k@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
    }

    /** A completed BTC payment worth received × rate yen. */
    private function completed(string $at, string $received = '0.1', string $rate = '15000000', string $status = 'confirmed', ?Merchant $m = null): Payment
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $p->forceFill(['status' => $status, 'received_amount' => $received, 'rate_jpy' => $rate, 'confirmed_at' => Carbon::parse($at),
            'merchant_id' => ($m ?? $this->merchant)->id])->save();

        return $p;
    }

    private function cashback(string $period, ?Merchant $m = null): array
    {
        return app(Cashbacks::class)->forMonth($m ?? $this->merchant, $period);
    }

    private function bank(Merchant $m): void
    {
        $m->update(['bank_account' => ['bank' => 'みなと銀行', 'bank_code' => '0001', 'branch' => '本店', 'branch_code' => '001',
            'type' => 'ordinary', 'number' => '1234567', 'holder' => 'ｶ)ﾃｽﾄ']]);
    }

    /** 月内1〜4回目は0.1%〜0.4%、5回目以降の決済にはすべて0.5%が適用される */
    public function test_fifth_and_later_payments_of_the_month_get_the_top_rate(): void
    {
        foreach (range(1, 7) as $d) {
            $this->completed("2026-12-0{$d} 10:00", '0.01');   // ¥150,000 each
        }
        $c = $this->cashback('2026-12');
        $this->assertSame([150, 300, 450, 600, 750, 750, 750], $c['rows']->pluck('amount')->all());
        $this->assertSame(['0.001000', '0.002000', '0.003000', '0.004000', '0.005000', '0.005000', '0.005000'], $c['rows']->pluck('rate')->all());
        $this->assertSame([7, 1050000, 3750], [$c['count'], $c['base'], $c['amount']]);
    }

    /** 円換算（受取数量×適用レート）は1円未満切り捨て、キャッシュバックも決済ごとに1円未満切り捨て */
    public function test_yen_value_and_cashback_are_truncated_per_payment(): void
    {
        $this->completed('2026-12-02 10:00', '0.00012345', '15000000.7');   // 1,851.75…  → ¥1,851 → 0.1% = 1.851 → ¥1
        $this->completed('2026-12-02 11:00', '0.00012345', '15000000.7');   // 0.2% = 3.702 → ¥3
        $c = $this->cashback('2026-12');
        $this->assertSame([1851, 1851], $c['rows']->pluck('yen')->all());
        $this->assertSame([1, 3], $c['rows']->pluck('amount')->all());
        $this->assertSame(4, $c['amount']);   // not floor(3702 × …) on the sum
    }

    /** 月の境界は日本時間：12/31 23:59:59 は12月、1/1 00:00:00 は1月の回数・金額に入る */
    public function test_month_boundary_is_tokyo_midnight(): void
    {
        $this->completed('2026-11-30 23:59:59');
        $this->completed('2026-12-01 00:00:00');
        $this->completed('2026-12-31 23:59:59');
        $this->completed('2027-01-01 00:00:00');
        $this->assertSame(1, $this->cashback('2026-11')['count']);
        $dec = $this->cashback('2026-12');
        $this->assertSame([2, 1500, 3000], [$dec['count'], $dec['rows'][0]['amount'], $dec['rows'][1]['amount']]);
        $jan = $this->cashback('2027-01');
        $this->assertSame([1, 1500], [$jan['count'], $jan['rows'][0]['amount']]);   // the count restarts at 1 in a new month
    }

    /** 対象は完了（確定・過剰入金）の本番決済のみ。未入金・検知中・不足・期限切れ・取消・テスト決済は数えない */
    public function test_only_completed_live_payments_count(): void
    {
        $this->completed('2026-12-02 10:00', status: 'overpaid');
        foreach (['awaiting_payment', 'detected', 'underpaid', 'expired', 'canceled'] as $s) {
            $this->completed('2026-12-02 10:00', status: $s);
        }
        $this->completed('2026-12-02 12:00')->forceFill(['livemode' => false])->save();
        $c = $this->cashback('2026-12');
        $this->assertSame([1, 1500], [$c['count'], $c['amount']]);
    }

    /** 返金した決済も回数・キャッシュバックの対象に含まれる（2026-12 オーナー決定） */
    public function test_refunded_payments_still_count(): void
    {
        $owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'o', 'email' => 'o@example.com', 'password' => 'correct-horse-42']);
        $p = $this->completed('2026-12-02 10:00');
        Refund::create(['public_id' => 'RF-0001', 'payment_id' => $p->id, 'merchant_id' => $this->merchant->id, 'scope' => 'full', 'amount_jpy' => 1000,
            'reason' => 'customer', 'method' => 'cash', 'status' => 'done', 'created_by' => $owner->id, 'refunded_at' => now()]);
        Refund::syncPaymentStatus($p);
        $this->completed('2026-12-03 10:00');
        $c = $this->cashback('2026-12');
        $this->assertSame([2, 4500], [$c['count'], $c['amount']]);   // the refunded one is still the 1st
    }

    /** 他の加盟店の決済は回数に影響しない（n回目は加盟店ごとに数える） */
    public function test_nth_is_counted_per_merchant(): void
    {
        $other = Merchant::create(['code' => 'M-0002', 'business_type' => 'corp', 'company' => '別会社', 'store_name' => '別店', 'industry' => 'retail',
            'usage' => 'terminal', 'representative' => 'x', 'email' => 'b@example.com', 'phone' => '03', 'enabled_currencies' => ['BTC']]);
        MerchantWallet::create(['merchant_id' => $other->id, 'currency' => 'BTC', 'address' => 'bc1qother']);
        $this->completed('2026-12-02 10:00', m: $other);
        $this->completed('2026-12-02 11:00');
        $this->completed('2026-12-02 12:00', m: $other);
        $this->assertSame([1500], $this->cashback('2026-12')['rows']->pluck('amount')->all());
        $this->assertSame([1500, 3000], $this->cashback('2026-12', $other)['rows']->pluck('amount')->all());
    }

    /** 最低振込額の境界：合計¥10,000ちょうどは振込予定、¥9,999は翌月繰越 */
    public function test_minimum_payout_boundary(): void
    {
        $this->assertSame(10000, Cashbacks::minPayout());
        $other = Merchant::create(['code' => 'M-0002', 'business_type' => 'corp', 'company' => '別会社', 'store_name' => '別店', 'industry' => 'retail',
            'usage' => 'terminal', 'representative' => 'x', 'email' => 'b@example.com', 'phone' => '03', 'enabled_currencies' => ['BTC']]);
        $this->bank($this->merchant);
        $this->completed('2026-12-02 10:00', '1', '10000000');           // ¥10,000,000 × 0.1% = ¥10,000
        $this->completed('2026-12-02 10:00', '1', '9999999', m: $other);  // ¥9,999.999 → ¥9,999
        $this->travelTo(Carbon::parse('2027-01-01 00:00:01'));
        $made = collect(app(Cashbacks::class)->confirm('2026-12', $this->admin))->keyBy('merchant_id');
        $this->assertSame(['unpaid', 10000], [$made[$this->merchant->id]->status, $made[$this->merchant->id]->total_jpy]);
        $this->assertSame(['carried', 9999], [$made[$other->id]->status, $made[$other->id]->total_jpy]);
        Mail::assertSent(CashbackMail::class, 1);   // only the payout is mailed
    }

    /** 繰越は複数月にわたり累積し、¥10,000に達した月に繰越分を含めて振込予定になる */
    public function test_carry_over_accumulates_until_the_minimum(): void
    {
        $this->bank($this->merchant);
        $this->completed('2026-12-05 10:00', '0.3');        // ¥4,500,000 × 0.1% = ¥4,500
        $this->completed('2027-01-05 10:00', '0.3');        // ¥4,500
        $this->completed('2027-02-05 10:00', '0.0667');     // ¥1,000,500 × 0.1% = ¥1,000
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        $svc = app(Cashbacks::class);
        $dec = $svc->confirm('2026-12', $this->admin)[0];
        $jan = $svc->confirm('2027-01', $this->admin)[0];
        $feb = $svc->confirm('2027-02', $this->admin)[0];
        $this->assertSame(['carried', 4500, 0, 4500], [$dec->status, $dec->amount_jpy, $dec->carried_in_jpy, $dec->total_jpy]);
        $this->assertSame(['carried', 4500, 4500, 9000], [$jan->status, $jan->amount_jpy, $jan->carried_in_jpy, $jan->total_jpy]);
        $this->assertSame(['unpaid', 1000, 9000, 10000, '2027-03-31'], [$feb->status, $feb->amount_jpy, $feb->carried_in_jpy, $feb->total_jpy, $feb->due_on->toDateString()]);
        // after a payout nothing is carried any more
        $this->assertSame(0, $svc->carriedInto($this->merchant->id, '2027-03'));
    }

    /** 対象決済がない加盟店には明細を作らない。確定済みの月を二重送信しても明細は重複しない */
    public function test_confirming_twice_creates_nothing_more(): void
    {
        $this->completed('2026-12-05 10:00');
        $this->travelTo(Carbon::parse('2027-01-02 10:00'));
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/confirm', ['period' => '2026-12'])->assertSessionHas('status');
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/confirm', ['period' => '2026-12'])->assertSessionHas('status');
        $this->assertSame(1, MerchantCashback::count());
        $this->assertSame('CB-2612-0001', MerchantCashback::value('number'));
    }

    /** 不正な対象月（13月・形式違い）は確定できず、未来の月は「まだ終わっていません」で止まる */
    public function test_bad_or_future_periods_are_refused(): void
    {
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/confirm', ['period' => '2026-13'])->assertSessionHasErrors('period');
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/confirm', ['period' => '26-12'])->assertSessionHasErrors('period');
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/confirm', ['period' => '2027-05'])->assertSessionHas('error');
        $this->assertSame(0, MerchantCashback::count());
    }

    /** 振込済みにする操作は二重に行えず、別の月の明細IDを混ぜても対象外になる */
    public function test_paid_bulk_cannot_pay_twice_or_cross_months(): void
    {
        $this->bank($this->merchant);
        $this->completed('2026-12-05 10:00', '10');   // ¥150,000,000 × 0.1% = ¥150,000
        $this->travelTo(Carbon::parse('2027-01-02 10:00'));
        $dec = app(Cashbacks::class)->confirm('2026-12', $this->admin)[0];
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/paid-bulk', ['period' => '2027-01', 'ids' => [$dec->id], 'paid_on' => '2027-01-02'])->assertSessionHas('error');
        $this->assertSame('unpaid', $dec->fresh()->status);
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/paid-bulk', ['period' => '2026-12', 'ids' => [$dec->id], 'paid_on' => '2027-01-03'])->assertSessionHasErrors('paid_on');   // future date
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/paid-bulk', ['period' => '2026-12', 'ids' => [$dec->id], 'paid_on' => '2027-01-02'])->assertSessionHas('status');
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/paid-bulk', ['period' => '2026-12', 'ids' => [$dec->id], 'paid_on' => '2027-01-02'])->assertSessionHas('error');
        $this->assertSame(['paid', '2027-01-02'], [$dec->fresh()->status, $dec->fresh()->paid_on->toDateString()]);
    }

    /** 振込口座が未登録の加盟店は振込データに含まれず、振込対象がなければファイルは作られない */
    public function test_merchants_without_a_bank_account_are_left_out_of_the_transfer_file(): void
    {
        Setting::updateOrCreate(['key' => 'transfer_source'], ['value' => ['requester_code' => '1234567890', 'requester_name' => 'ｶﾞﾈﾂﾁ', 'bank_code' => '0005',
            'bank_name' => 'ﾐﾅﾄ', 'branch_code' => '123', 'branch_name' => 'ﾎﾝﾃﾝ', 'type' => 'ordinary', 'number' => '7654321']]);
        $this->completed('2026-12-05 10:00', '10');
        $this->travelTo(Carbon::parse('2027-01-02 10:00'));
        $dec = app(Cashbacks::class)->confirm('2026-12', $this->admin)[0];
        $this->assertSame(['unpaid', null], [$dec->status, $dec->bank]);
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/transfer', ['period' => '2026-12', 'transfer_on' => '2027-01-05'])->assertSessionHas('error');
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/transfer', ['period' => '2026-12', 'transfer_on' => '2027-01-01'])->assertSessionHasErrors('transfer_on');   // past
    }

    /** 加盟店画面のキャッシュバック明細には他の加盟店の明細が表示されない */
    public function test_merchants_see_only_their_own_statements(): void
    {
        $other = Merchant::create(['code' => 'M-0002', 'business_type' => 'corp', 'company' => '別会社', 'store_name' => '別店', 'industry' => 'retail',
            'usage' => 'terminal', 'representative' => 'x', 'email' => 'b@example.com', 'phone' => '03', 'enabled_currencies' => ['BTC']]);
        $this->completed('2026-12-05 10:00', '10', m: $other);   // ¥150,000
        $this->completed('2026-12-05 10:00', '0.1');             // ¥1,500
        $this->travelTo(Carbon::parse('2027-01-02 10:00'));
        app(Cashbacks::class)->confirm('2026-12', $this->admin);
        $user = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'o', 'email' => 'o@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($user, 'merchant')->get('/merchant/cashback')->assertOk()->assertSee('¥1,500')->assertDontSee('¥150,000');
        $this->actingAs($user, 'merchant')->get('/merchant/cashback/2026-12')->assertOk()->assertDontSee('¥150,000');
        $this->actingAs($user, 'merchant')->get('/merchant/cashback/2027-02')->assertNotFound();   // a future month
        $this->actingAs($user, 'merchant')->get('/merchant/cashback/CB-2612-0001')->assertNotFound();
    }
}
