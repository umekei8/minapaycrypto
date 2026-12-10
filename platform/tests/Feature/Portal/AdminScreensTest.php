<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\AuditLog;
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

    public function test_admin_edits_terminal_serial_location_and_receipt_name(): void
    {
        $this->setUpMerchant();
        $t = Terminal::create(['serial' => 'ANDROID-abc', 'device_no' => 'T-00009', 'merchant_id' => $this->merchant->id, 'status' => 'active']);
        Terminal::create(['serial' => 'Z108-TAKEN', 'device_no' => 'T-00010', 'status' => 'stock']);
        $admin = $this->admin('admin');

        $this->actingAs($admin, 'admin')->put("/admin/terminals/{$t->id}", ['serial' => 'Z108-TAKEN'])->assertSessionHasErrors('serial');
        $this->actingAs($admin, 'admin')->put("/admin/terminals/{$t->id}", ['serial' => 'bad serial!'])->assertSessionHasErrors('serial');
        $this->actingAs($admin, 'admin')->put("/admin/terminals/{$t->id}", ['serial' => 'Z108-0042', 'location' => 'レジ2', 'receipt_name' => '喫茶みなと 駅前店', 'memo' => '交換品'])
            ->assertRedirect()->assertSessionHas('status', '端末情報を更新しました。');
        $t->refresh();
        $this->assertSame(['Z108-0042', 'レジ2', '喫茶みなと 駅前店', '交換品'], [$t->serial, $t->location, $t->receipt_name, $t->memo]);
        $log = AuditLog::where('action', 'terminal.updated')->latest('id')->first();
        $this->assertSame('ANDROID-abc', $log->before['serial']);

        $this->actingAs($this->admin('viewer'), 'admin')->put("/admin/terminals/{$t->id}", ['serial' => 'Z108-0043'])->assertForbidden();
    }
}
