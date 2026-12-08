<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class SystemTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    public function test_maintenance_stops_everything_but_admin_and_is_logged(): void
    {
        $this->setUpMerchant();
        $super = AdminUser::create(['name' => '佐藤', 'email' => 's@example.com', 'password' => 'correct-horse-42', 'role' => 'super']);
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $viewer = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $user = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'x', 'email' => 'm@example.com', 'password' => 'correct-horse-42']);
        [, $key] = ApiKey::issue($this->merchant, null);

        $this->actingAs($viewer, 'admin')->get('/admin/system')->assertForbidden();
        $this->actingAs($admin, 'admin')->get('/admin/system')->assertOk()->assertSee('切り替えはスーパー管理者だけ');
        $this->actingAs($admin, 'admin')->put('/admin/system/maintenance', ['enabled' => '1'])->assertForbidden();
        $this->actingAs($super, 'admin')->put('/admin/system/maintenance', ['enabled' => '1', 'message' => '12/10 2:00〜4:00 メンテナンス'])->assertSessionHas('status');

        $this->actingAs($user, 'merchant')->get('/merchant/payments')->assertStatus(503)->assertSee('12/10 2:00〜4:00 メンテナンス');
        $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json'])->getJson('/api/v1/payments')
            ->assertStatus(503)->assertJsonPath('error.code', 'maintenance');
        $this->flushHeaders()->actingAs($admin, 'admin')->get('/admin/system')->assertOk()->assertSee('settings.maintenance')->assertSee('佐藤');

        $this->actingAs($super, 'admin')->put('/admin/system/maintenance', ['enabled' => '0'])->assertSessionHas('status');
        $this->actingAs($user, 'merchant')->get('/merchant/payments')->assertOk();
        $this->assertSame(2, AuditLog::where('action', 'settings.maintenance')->count());
        $this->actingAs($admin, 'admin')->get('/admin/system?actor=merchant')->assertOk()->assertDontSee('settings.maintenance');
    }
}
