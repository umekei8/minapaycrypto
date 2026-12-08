<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class ManualTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    public function test_each_portal_has_its_manual_and_links_to_real_screens(): void
    {
        $this->setUpMerchant();
        foreach (config('manuals') as $portal => $m) {
            foreach ($m['secs'] as [, $items]) {
                foreach ($items as [$title, $route]) {
                    $this->assertTrue($route === null || Route::has($route), "{$portal}: {$title} → {$route}");
                }
            }
        }
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($admin, 'admin')->get('/admin/manual')->assertOk()->assertSee('Admin 管理画面 マニュアル')->assertSee('この画面を開く');
        $user = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'x', 'email' => 'm@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($user, 'merchant')->get('/merchant/manual')->assertOk()->assertSee('キャッシュバック')->assertSee(config('operator.support_email'));
    }
}
