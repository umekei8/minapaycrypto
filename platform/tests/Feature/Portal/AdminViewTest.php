<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\LoginHistory;
use App\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class AdminViewTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private function openView(AdminUser $admin): string
    {
        $res = $this->actingAs($admin, 'admin')->post("/admin/merchants/{$this->merchant->id}/view-as");
        $res->assertRedirect();
        $this->assertMatchesRegularExpression('#/merchant/view-as/[A-Za-z0-9]{48}$#', $res->headers->get('Location'));

        return parse_url($res->headers->get('Location'), PHP_URL_PATH);
    }

    public function test_operator_views_the_merchant_portal_read_only(): void
    {
        $this->setUpMerchant();
        $owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'o', 'email' => 'owner@example.com', 'password' => 'correct-horse-42']);
        $viewer = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->post("/admin/merchants/{$this->merchant->id}/view-as")->assertForbidden();

        $admin = AdminUser::create(['name' => '運営太郎', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'reviewer']);
        $this->actingAs($admin, 'admin')->get("/admin/merchants/{$this->merchant->id}")->assertOk()->assertSee('加盟店画面を確認');
        $path = $this->openView($admin);
        $this->assertDatabaseHas('audit_logs', ['action' => 'merchant.viewed_as', 'subject_id' => $this->merchant->id]);

        $this->get($path)->assertRedirect('/merchant');
        $this->assertAuthenticatedAs($owner, 'merchant');
        $this->get('/merchant')->assertOk()->assertSee('運営の閲覧専用モード（運営太郎）');
        $this->get('/merchant/payments')->assertOk();
        $this->put('/merchant/settings/notifications', ['notify_email' => 'x@example.com', 'notify_level' => 'all'])->assertForbidden();
        $this->assertNull($this->merchant->fresh()->notify_email);
        $this->get('/merchant/agent/open')->assertForbidden();
        // The admin portal itself is not restricted
        $this->get('/admin/merchants')->assertOk();
        $this->assertSame(0, LoginHistory::where('user_type', 'merchant')->count());

        $this->get($path)->assertRedirect('/merchant/login');   // one-time token

        $this->post('/merchant/view-as/end')->assertRedirect("/admin/merchants/{$this->merchant->id}");
        $this->assertGuest('merchant');
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_the_view_expires(): void
    {
        $this->setUpMerchant();
        MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'o', 'email' => 'owner@example.com', 'password' => 'correct-horse-42']);
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->get($this->openView($admin))->assertRedirect('/merchant');
        $this->travel(31)->minutes();
        $this->get('/merchant')->assertRedirect('/merchant/login');
        $this->assertGuest('merchant');
    }

    public function test_no_owner_means_no_view(): void
    {
        $this->setUpMerchant();
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->actingAs($admin, 'admin')->from("/admin/merchants/{$this->merchant->id}")->post("/admin/merchants/{$this->merchant->id}/view-as")
            ->assertRedirect("/admin/merchants/{$this->merchant->id}")->assertSessionHasErrors('view');
    }
}
