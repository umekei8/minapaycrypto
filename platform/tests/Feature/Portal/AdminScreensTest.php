<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\Terminal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class AdminScreensTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private function admin(string $role): AdminUser
    {
        return AdminUser::create(['name' => $role, 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    public function test_payments_and_terminals_lists_and_details(): void
    {
        $this->setUpMerchant();
        $p = $this->pay(['amount_jpy' => 1500, 'currency' => 'ETH']);
        $t = Terminal::create(['serial' => 'Z108-9', 'device_no' => 'T-00009', 'merchant_id' => $this->merchant->id, 'status' => 'active']);
        $viewer = $this->admin('viewer');

        $this->actingAs($viewer, 'admin')->get('/admin/payments')->assertOk()->assertSee($p->public_id)->assertSee('テスト店');
        $this->actingAs($viewer, 'admin')->get('/admin/payments?merchant=M-9999')->assertOk()->assertDontSee($p->public_id);
        $this->actingAs($viewer, 'admin')->get('/admin/payments/'.$p->public_id)->assertOk()->assertSee('M-0001');
        $this->actingAs($viewer, 'admin')->get('/admin/terminals')->assertOk()->assertSee('T-00009');
        $this->actingAs($viewer, 'admin')->get("/admin/terminals/{$t->id}")->assertOk()->assertDontSee('遠隔停止');
        $this->actingAs($viewer, 'admin')->post("/admin/terminals/{$t->id}/stop", ['reason' => 'x'])->assertForbidden();

        $admin = $this->admin('admin');
        $this->actingAs($admin, 'admin')->post("/admin/terminals/{$t->id}/stop")->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'admin')->post("/admin/terminals/{$t->id}/stop", ['reason' => '盗難の届出'])->assertRedirect();
        $this->assertSame('stopped', $t->fresh()->status);
        $this->actingAs($admin, 'admin')->get("/admin/terminals/{$t->id}")->assertSee('盗難の届出');
    }
}
