<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Services\Dashboard\Stats;
use App\Services\Payments\Alerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'owner@example.com', 'password' => 'correct-horse-42']);
    }

    private function completed(string $currency, string $amount, string $at, string $status = 'confirmed'): Payment
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => $currency]);
        $p->forceFill(['status' => $status, 'received_amount' => $amount, 'confirmed_at' => Carbon::parse($at)])->save();

        return $p;
    }

    public function test_counts_only_completed_payments_of_this_month(): void
    {
        $this->completed('BTC', '0.001', '2026-12-01 09:30');
        $this->completed('BTC', '0.002', '2026-12-10 10:00', 'overpaid');
        $this->completed('XRP', '10', '2026-12-09 23:59');
        $this->completed('XRP', '99', '2026-11-30 23:59');          // last month: daily chart only
        $this->completed('BTC', '5', '2026-11-05 10:00');           // same days of last month
        $this->pay(['amount_jpy' => 1000, 'currency' => 'ETH']);      // still waiting

        $s = app(Stats::class)->for($this->merchant->id);
        $this->assertSame(3, $s['count']);
        $this->assertSame(1, $s['prev_count']);                     // 11-01 .. 11-10 12:00: only 11-05
        $this->assertSame('0.003', rtrim(rtrim($s['coins']['BTC']['qty'], '0'), '.'));
        $this->assertSame(2, $s['coins']['BTC']['count']);
        $this->assertSame(15000000 * 0.003 + 300 * 10, (float) $s['total_yen']);
        $this->assertSame(1, $s['daily']['2026-11-30']);
        $this->assertSame(1, $s['daily']['2026-12-10']);
        $this->assertSame(1, $s['hours'][9]);
        $this->assertSame(['terminal' => 3], $s['channels']);
    }

    public function test_merchant_and_admin_dashboards_render(): void
    {
        $p = $this->completed('BTC', '0.001', '2026-12-10 09:00');
        $q = $this->pay(['amount_jpy' => 1000, 'currency' => 'XRP']);
        $q->forceFill(['status' => 'detected'])->save();
        app(Alerts::class)->raise('delay', $q, '遅延の説明');
        app(Alerts::class)->raise('monitor_error', null, '監視の説明', 'BTC');

        $this->actingAs($this->owner, 'merchant')->get('/merchant')->assertOk()
            ->assertSee('承認待ちの決済が1件')->assertSee('遅延の説明')->assertDontSee('監視の説明')
            ->assertSee($p->public_id)->assertSee('≒ ¥15,000');

        $admin = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($admin, 'admin')->get('/admin')->assertOk()
            ->assertSee('未処理） 2件')->assertSee('テスト店')->assertSee('1店');
    }
}
