<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\Merchant;
use App\Models\PaymentTransaction;
use App\Services\Marketing\LiveMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class LiveMapTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    public function test_prefecture_is_read_from_the_address(): void
    {
        $map = app(LiveMap::class);
        $this->assertSame('東京都', $map->prefecture('東京都千代田区1-1'));
        $this->assertSame('京都府', $map->prefecture('〒600-8001 京都府京都市'));
        $this->assertSame('北海道', $map->prefecture('北海道札幌市'));
        $this->assertNull($map->prefecture('千代田区1-1'));
    }

    public function test_map_aggregates_completed_live_payments(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 12:30:00'));
        $this->setUpMerchant();
        $this->merchant->update(['address' => '大阪府大阪市北区1-1']);
        $done = function (string $cur, int $minutesAgo, string $from, bool $live = true) {
            $p = $this->pay(['amount_jpy' => 5000, 'currency' => $cur]);
            $p->update(['status' => 'confirmed', 'confirmed_at' => now()->subMinutes($minutesAgo), 'received_amount' => '0.001', 'livemode' => $live]);
            PaymentTransaction::create(['payment_id' => $p->id, 'tx_hash' => 'tx'.$p->id, 'amount' => '0.001', 'from_address' => $from,
                'detected_at' => now()->subMinutes($minutesAgo), 'status' => 'confirmed', 'confirmations' => 3]);
        };
        $done('BTC', 5, 'bc1qA');
        $done('BTC', 30, 'BC1QA');
        $done('ETH', 120, '0xB');
        $done('BTC', 3, 'bc1qT', false);   // sandbox: excluded
        $this->pay(['amount_jpy' => 9000, 'currency' => 'BTC']);   // not completed: excluded

        $map = app(LiveMap::class);
        $s = $map->summary($map->payments('hour', null, null), 'hour');
        $this->assertSame(2, $s['count']);
        $this->assertSame(['大阪府' => 2], $s['regions']);
        $this->assertTrue($s['points'][0]['recent']);
        $this->assertSame([1, 1.0, 1], [$s['wallets'], $s['repeat_rate'], $s['new_wallets']]);

        $day = $map->summary($map->payments('today', null, null), 'today');
        $this->assertSame([3, 5000, 2], [$day['count'], $day['average'], $day['wallets']]);
        $this->assertSame(['小売' => 3], $day['industries']);
        $this->assertSame(1, $map->payments('today', 'ETH', null)->count());
        $this->assertSame(0, $map->payments('today', null, 'food')->count());

        $admin = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($admin, 'admin')->get('/admin/map?period=today')->assertOk()->assertSee('大阪府：3件')->assertSee('<circle class="ring"', false);
        $csv = $this->actingAs($admin, 'admin')->get('/admin/map/csv?period=today&currency=ETH')->streamedContent();
        $this->assertStringContainsString('M-0001,テスト店,大阪府,小売', $csv);
        $this->assertSame(2, substr_count($csv, "\n"));
    }

    public function test_unknown_address_is_counted_but_not_plotted(): void
    {
        $this->setUpMerchant();
        Merchant::whereKey($this->merchant->id)->update(['address' => '住所未登録']);
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $p->update(['status' => 'confirmed', 'confirmed_at' => now(), 'received_amount' => '0.001']);
        $map = app(LiveMap::class);
        $s = $map->summary($map->payments('hour', null, null), 'hour');
        $this->assertSame(['不明' => 1], $s['regions']);
        $this->assertSame([], $s['points']);
        $this->assertSame([null, 0], [$s['repeat_rate'], $s['wallets']]);
    }
}
