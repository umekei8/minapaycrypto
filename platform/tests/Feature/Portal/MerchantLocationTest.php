<?php

namespace Tests\Feature\Portal;

use App\Models\AuditLog;
use App\Models\MerchantUser;
use App\Services\Locations\Geocoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class MerchantLocationTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    public function test_coordinates_come_from_the_address_and_follow_its_changes(): void
    {
        $this->setUpMerchant();
        Http::fake(['msearch.gsi.go.jp/*' => fn ($r) => Http::response(str_starts_with($r['q'], '東京都')
            ? [['geometry' => ['coordinates' => [139.7671248, 35.6812362], 'type' => 'Point'], 'properties' => ['title' => '東京都千代田区丸の内一丁目']]] : [])]);
        $this->merchant->update(['address' => '東京都千代田区丸の内1-9-1']);
        $this->assertSame('東京都', $this->merchant->fresh()->prefecture);

        $this->assertSame(1, app(Geocoder::class)->fillMissing());
        $m = $this->merchant->fresh();
        $this->assertSame(['35.6812362', '139.7671248', 'geocode'], [$m->latitude, $m->longitude, $m->location_source]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'AddressSearch') && $r['q'] === '東京都千代田区丸の内1-9-1');

        // A new address drops the old coordinates; nothing found keeps them empty until a later try.
        $m->update(['address' => '大阪府大阪市北区梅田3-1-1']);
        $this->assertSame([null, '大阪府'], [$m->fresh()->latitude, $m->fresh()->prefecture]);
        $this->assertSame(0, app(Geocoder::class)->fillMissing());
        $this->assertNotNull($m->fresh()->location_checked_at);
        $this->assertSame(0, app(Geocoder::class)->fillMissing());   // not retried within a day
    }

    public function test_owner_sets_map_listing_and_a_manual_pin(): void
    {
        $this->setUpMerchant();
        $owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'owner@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $staff = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '佐藤', 'email' => 'staff@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);

        $this->actingAs($owner, 'merchant')->get('/merchant/profile')->assertOk()->assertSee('地図への掲載・店舗の位置');
        $this->actingAs($staff, 'merchant')->post('/merchant/profile/map', ['map_listed' => 1])->assertForbidden();
        $this->actingAs($owner, 'merchant')->post('/merchant/profile/map', ['latitude' => 10, 'longitude' => 139])->assertSessionHasErrors('latitude');
        $this->actingAs($owner, 'merchant')->post('/merchant/profile/map', ['map_listed' => 1, 'map_description' => '駅前のカフェ', 'map_hours' => '10:00〜19:00',
            'latitude' => '35.6812', 'longitude' => '139.7671'])->assertRedirect('/merchant/profile');
        $m = $this->merchant->fresh();
        $this->assertSame([true, '駅前のカフェ', 'manual', '35.6812000'], [$m->map_listed, $m->map_description, $m->location_source, $m->latitude]);
        $this->assertNotNull(AuditLog::where('action', 'merchant.map_updated')->first());

        // A hand-set pin is not overwritten by the background lookup.
        Http::fake();
        app(Geocoder::class)->fillMissing();
        Http::assertNothingSent();
    }
}
