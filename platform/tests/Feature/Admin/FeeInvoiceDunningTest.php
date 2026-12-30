<?php

namespace Tests\Feature\Admin;

use App\Mail\FeeInvoiceMail;
use App\Models\AdminUser;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use App\Models\MonthClose;
use App\Services\Billing\Dunning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class FeeInvoiceDunningTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(string $number, string $due, array $over = []): FeeInvoice
    {
        $merchant = Merchant::firstOrCreate(['code' => 'M-0001'], ['business_type' => 'corp', 'company' => '株式会社喫茶', 'store_name' => '喫茶みなと', 'industry' => 'food',
            'usage' => 'online', 'enabled_currencies' => ['BTC'], 'representative' => 'x', 'email' => 'cafe@example.com', 'phone' => '03-0000-0000', 'address' => '東京都']);

        $close = MonthClose::firstOrCreate(['period' => '2026-11'], ['status' => 'confirmed', 'rates' => [], 'rates_fetched_at' => '2026-11-30 23:59', 'confirmed_at' => '2026-12-01 09:00']);

        return FeeInvoice::forceCreate($over + ['number' => $number, 'merchant_id' => $merchant->id, 'month_close_id' => $close->id, 'period' => '2026-11', 'lines' => [], 'issuer' => ['company' => '株式会社ガネッチ', 'postal' => '100-0001', 'address' => '東京都千代田区1-1', 'registration_number' => 'T1234567890123', 'bank' => 'みなと銀行 本店 普通 7654321'],
            'subtotal_jpy' => 1000, 'tax_jpy' => 100, 'total_jpy' => 1100, 'tax_rate' => '0.1000', 'issued_on' => '2026-12-01', 'due_on' => $due, 'status' => 'unpaid']);
    }

    public function test_reminders_follow_the_schedule_once_each(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-20 10:00'));
        $inv = $this->invoice('INV-2611-0001', '2026-12-31');
        $paid = $this->invoice('INV-2611-0002', '2026-12-31', ['status' => 'paid', 'paid_on' => '2026-12-10', 'period' => '2026-10']);
        $d = app(Dunning::class);

        $this->assertSame(0, $d->run());                           // 11 days before: nothing
        $this->travelTo(Carbon::parse('2026-12-24 10:00'));
        $this->assertSame(1, $d->run());                           // 7 days before
        $this->assertSame(0, $d->run());                           // once
        Mail::assertSent(FeeInvoiceMail::class, fn ($m) => $m->kind === 'due_soon' && $m->hasTo('cafe@example.com') && str_contains($m->render(), '期限が近づいて'));
        $this->travelTo(Carbon::parse('2027-01-01 10:00'));
        $this->assertSame(1, $d->run());                           // the day after
        $this->assertTrue($inv->fresh()->isOverdue());
        $this->assertFalse($inv->fresh()->isDunning());
        $this->travelTo(Carbon::parse('2027-01-07 10:00'));
        $this->assertSame(1, $d->run());                           // due + 7
        Mail::assertSent(FeeInvoiceMail::class, fn ($m) => $m->kind === 'final' && str_contains($m->render(), '2か月続いた場合はサービスのご利用を停止し'));
        $this->assertTrue($inv->fresh()->isDunning());
        $this->assertSame(['due_soon', 'overdue', 'final'], array_keys($inv->fresh()->reminders));
        Mail::assertSent(FeeInvoiceMail::class, 3);
        Mail::assertNotSent(FeeInvoiceMail::class, fn ($m) => $m->invoice->is($paid));

        // a late find gets only its latest step
        $late = $this->invoice('INV-2611-0003', '2026-12-25', ['period' => '2026-09']);
        $this->assertSame(1, $d->run());
        $this->assertSame(['due_soon' => 'skipped', 'overdue' => 'skipped'], array_intersect_key($late->fresh()->reminders, array_flip(['due_soon', 'overdue'])));
        Mail::assertSent(FeeInvoiceMail::class, 4);

        // the operator sees 督促中, then the warning after 30 days (suspension comes at + 2 months, see NonpaymentTest)
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->actingAs($admin, 'admin')->get('/admin/fee-invoices?status=dunning')->assertOk()->assertSee('INV-2611-0001')->assertSee('督促中')->assertDontSee('INV-2611-0002');
        $this->travelTo(Carbon::parse('2027-01-30 10:00'));
        $this->actingAs($admin, 'admin')->get('/admin/fee-invoices?status=suspend')->assertOk()->assertSee('INV-2611-0001')->assertSee('期限+30日・2か月で利用停止');
        $this->assertSame('active', Merchant::first()->status);
        $this->actingAs($admin, 'admin')->get('/admin/fee-invoices/INV-2611-0001')->assertOk()->assertSee('督促（2回目）を自動送信');
        $this->actingAs($admin, 'admin')->get('/admin')->assertOk()->assertSee('利用料 期限+30日以上（2か月で利用停止・3か月で解約）')->assertSee('収益サマリー');
    }
}
