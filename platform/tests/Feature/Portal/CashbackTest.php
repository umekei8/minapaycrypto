<?php

namespace Tests\Feature\Portal;

use App\Mail\CashbackMail;
use App\Models\AdminUser;
use App\Models\MerchantCashback;
use App\Models\MerchantUser;
use App\Models\Setting;
use App\Services\Billing\Cashbacks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class CashbackTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00'));
        $this->setUpMerchant();
        $this->admin = AdminUser::create(['name' => 'k', 'email' => 'k@example.com', 'password' => 'correct-horse-42', 'role' => 'accounting']);
    }

    /** A completed payment of 0.1 BTC at ¥15,000,000 = ¥1,500,000. */
    private function completed(string $at): void
    {
        $this->rate('BTC', '15000000');
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $p->forceFill(['status' => 'confirmed', 'received_amount' => '0.1', 'rate_jpy' => '15000000', 'confirmed_at' => Carbon::parse($at)])->save();
    }

    public function test_tiers_carry_over_and_payout(): void
    {
        Mail::fake();
        foreach (['2026-12-03', '2026-12-10', '2026-12-20'] as $d) {
            $this->completed($d);
        }
        // 1st 0.1%, 2nd 0.2%, 3rd 0.3% of ¥1,500,000
        $m = app(Cashbacks::class)->forMonth($this->merchant, '2026-12');
        $this->assertSame([3, 4500000, 9000, [1500, 3000, 4500]], [$m['count'], $m['base'], $m['amount'], $m['rows']->pluck('amount')->all()]);

        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/confirm', ['period' => '2026-12'])->assertSessionHas('error');   // month not over
        $this->travelTo(Carbon::parse('2027-01-02 10:00:00'));
        $this->actingAs($this->admin, 'admin')->get('/admin/cashback?period=2026-12')->assertOk()->assertSee('2026年12月分を確定する');
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/confirm', ['period' => '2026-12'])->assertSessionHas('status');
        $dec = MerchantCashback::firstOrFail();
        $this->assertSame(['CB-2612-0001', 'carried', 9000, 9000], [$dec->number, $dec->status, $dec->amount_jpy, $dec->total_jpy]);   // under ¥10,000
        Mail::assertNothingSent();

        $this->completed('2027-01-15');
        $this->travelTo(Carbon::parse('2027-02-01 10:00:00'));
        // January cannot be skipped over December, which is done; with a bank account the payout goes into the file
        $this->merchant->update(['bank_account' => ['bank' => 'みなと銀行', 'bank_code' => '0001', 'branch' => '本店', 'branch_code' => '001',
            'type' => 'ordinary', 'number' => '1234567', 'holder' => 'ｶ)ﾃｽﾄ']]);
        $this->assertSame([], app(Cashbacks::class)->blockers('2027-01'));
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/confirm', ['period' => '2027-01'])->assertSessionHas('status');
        $jan = MerchantCashback::where('period', '2027-01')->firstOrFail();
        $this->assertSame(['CB-2701-0001', 'unpaid', 1500, 9000, 10500, '2027-02-28', '1234567'],
            [$jan->number, $jan->status, $jan->amount_jpy, $jan->carried_in_jpy, $jan->total_jpy, $jan->due_on->toDateString(), $jan->bank['number']]);
        Mail::assertSent(CashbackMail::class, fn ($mail) => $mail->hasTo('shop@example.com') && ! str_contains($mail->render(), '1234567'));

        // transfer file and payout
        Setting::updateOrCreate(['key' => 'transfer_source'], ['value' => ['requester_code' => '1234567890', 'requester_name' => 'ｶﾞﾈﾂﾁ', 'bank_code' => '0005',
            'bank_name' => 'ﾐﾅﾄ', 'branch_code' => '123', 'branch_name' => 'ﾎﾝﾃﾝ', 'type' => 'ordinary', 'number' => '7654321']]);
        $res = $this->actingAs($this->admin, 'admin')->post('/admin/cashback/transfer', ['period' => '2027-01', 'transfer_on' => '2027-02-27']);
        $res->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="cashback-202701-20270227.txt"');
        $lines = explode("\r\n", rtrim($res->getContent(), "\r\n"));
        $this->assertCount(4, $lines);
        $this->assertSame('0000010500', substr($lines[1], 80, 10));
        $this->actingAs($this->admin, 'admin')->post('/admin/cashback/paid-bulk', ['period' => '2027-01', 'ids' => [$jan->id], 'paid_on' => '2027-02-01'])->assertSessionHas('status');
        $this->assertSame('paid', $jan->fresh()->status);

        // the merchant's pages
        $user = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($user, 'merchant')->get('/merchant/cashback')->assertOk()->assertSee('2027年1月')->assertSee('¥10,500')->assertSee('****567')->assertDontSee('1234567');
        $this->actingAs($user, 'merchant')->get('/merchant/cashback/2026-12')->assertOk()->assertSee('翌月へ繰越')->assertSee('¥4,500');
        $this->actingAs($user, 'merchant')->get('/merchant/cashback/2027-13')->assertNotFound();
        $this->actingAs($this->admin, 'admin')->get('/admin/cashback/CB-2701-0001')->assertOk()->assertSee('¥10,500');
    }

    public function test_months_are_confirmed_in_order(): void
    {
        $this->completed('2026-12-03');
        $this->travelTo(Carbon::parse('2027-02-02 10:00:00'));
        $this->assertNotEmpty(app(Cashbacks::class)->blockers('2027-01'));   // December is still open
        $this->assertCount(1, app(Cashbacks::class)->confirm('2026-12', $this->admin));
        $this->assertSame([], app(Cashbacks::class)->blockers('2027-01'));
        // January: no payments but December carried ¥1,500 → a statement carrying it again
        $jan = app(Cashbacks::class)->confirm('2027-01', $this->admin);
        $this->assertSame(['carried', 0, 1500, 1500], [$jan[0]->status, $jan[0]->amount_jpy, $jan[0]->carried_in_jpy, $jan[0]->total_jpy]);
    }
}
