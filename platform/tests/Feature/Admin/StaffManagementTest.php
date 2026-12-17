<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\TwoFactorSetting;
use App\Notifications\InvitationNotification;
use App\Services\Auth\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'super', string $email = 'sato@example.com'): AdminUser
    {
        return AdminUser::create(['name' => $role, 'email' => $email, 'password' => 'correct-horse-42', 'role' => $role]);
    }

    public function test_bootstrap_creates_first_super_admin_once_and_invitation_sets_password(): void
    {
        Notification::fake();
        Mail::fake();
        $this->artisan('mp:bootstrap-admin', ['email' => 'Owner@Example.com'])->assertSuccessful();
        $this->artisan('mp:bootstrap-admin', ['email' => 'other@example.com'])->assertSuccessful();
        $this->assertSame(1, AdminUser::count());
        $admin = AdminUser::first();
        $this->assertSame(['owner@example.com', 'super'], [$admin->email, $admin->role]);

        $token = null;
        Notification::assertSentTo($admin, InvitationNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        // A password-reset form cannot consume an invitation token, and vice versa.
        $this->post('/admin/reset-password', ['token' => $token, 'email' => 'owner@example.com', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'])
            ->assertSessionHasErrors('email');
        $this->post('/admin/reset-password', ['invite' => 1, 'token' => $token, 'email' => 'owner@example.com', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'])
            ->assertRedirect('/admin/login');
        $this->assertTrue(Hash::check('brand-new-pass-1', $admin->fresh()->password));
        $this->assertSame(1, AuditLog::where('action', 'password.initial_set')->count());
    }

    public function test_bootstrap_mail_failure_does_not_fail_deploy_and_is_retried_once(): void
    {
        $this->mock(Invitations::class, function ($m) {
            $m->shouldReceive('send')->once()->andThrow(new RuntimeException('Email "no-reply" does not comply with addr-spec of RFC 2822.'));
        });
        $this->artisan('mp:bootstrap-admin', ['email' => 'owner@example.com'])->assertSuccessful();
        $this->assertSame(1, AdminUser::count());
        $this->assertFalse(AuditLog::where('action', 'admin.bootstrap_mailed')->exists());

        // Mail settings fixed: the next deploy sends it, the one after does nothing.
        $this->forgetMock(Invitations::class);
        Notification::fake();
        $this->artisan('mp:bootstrap-admin', ['email' => 'owner@example.com'])->assertSuccessful();
        $this->artisan('mp:bootstrap-admin', ['email' => 'owner@example.com'])->assertSuccessful();
        Notification::assertSentToTimes(AdminUser::first(), InvitationNotification::class, 1);
        $this->assertSame(1, AdminUser::count());
    }

    public function test_password_is_set_even_if_the_security_notice_cannot_be_sent(): void
    {
        Notification::fake();
        $this->artisan('mp:bootstrap-admin', ['email' => 'owner@example.com']);
        $token = null;
        Notification::assertSentTo(AdminUser::first(), InvitationNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        // A broken sender address makes the real mailer throw (as it did in production).
        config(['mail.default' => 'array', 'mail.from.address' => 'no-reply']);
        $this->post('/admin/reset-password', ['invite' => 1, 'token' => $token, 'email' => 'owner@example.com', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'])
            ->assertRedirect('/admin/login');
        $this->assertTrue(Hash::check('brand-new-pass-1', AdminUser::first()->password));
    }

    public function test_invitation_link_expires_after_72_hours(): void
    {
        Notification::fake();
        $this->artisan('mp:bootstrap-admin', ['email' => 'owner@example.com']);
        $token = null;
        Notification::assertSentTo(AdminUser::first(), InvitationNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        $this->travel(73)->hours();
        $this->post('/admin/reset-password', ['invite' => 1, 'token' => $token, 'email' => 'owner@example.com', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'])
            ->assertSessionHasErrors('email');
    }

    public function test_only_super_admins_can_manage_staff(): void
    {
        $viewer = $this->admin('admin', 'a@example.com');
        $this->actingAs($viewer, 'admin')->get('/admin/staff')->assertForbidden();
        $this->actingAs($viewer, 'admin')->get('/admin')->assertOk()->assertDontSee('担当者管理');
        $super = $this->admin();
        $this->actingAs($super, 'admin')->get('/admin')->assertSee('担当者管理');
        $this->actingAs($super, 'admin')->get('/admin/staff')->assertOk()->assertSee('a@example.com');
    }

    public function test_adding_staff_sends_invitation_and_is_logged(): void
    {
        Notification::fake();
        $super = $this->admin();
        $this->actingAs($super, 'admin')->post('/admin/staff', ['name' => '鈴木', 'email' => 'Suzuki@Example.com', 'role' => 'reviewer'])
            ->assertRedirect('/admin/staff');
        $new = AdminUser::where('email', 'suzuki@example.com')->firstOrFail();
        $this->assertSame('reviewer', $new->role);
        Notification::assertSentTo($new, InvitationNotification::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.created', 'actor_id' => $super->id, 'subject_id' => $new->id]);
        $this->actingAs($super, 'admin')->post('/admin/staff', ['name' => 'x', 'email' => 'suzuki@example.com', 'role' => 'viewer'])->assertSessionHasErrors('email');
        $this->actingAs($super, 'admin')->post('/admin/staff', ['name' => 'x', 'email' => 'y@example.com', 'role' => 'root'])->assertSessionHasErrors('role');
    }

    public function test_no_self_lockout_and_last_super_admin_is_protected(): void
    {
        $super = $this->admin();
        $this->actingAs($super, 'admin')->put("/admin/staff/{$super->id}", ['name' => 'Sato', 'role' => 'viewer', 'status' => 'active'])->assertSessionHasErrors('role');
        $this->assertSame('super', $super->fresh()->role);

        $other = $this->admin('super', 'b@example.com');
        $other->update(['status' => 'suspended']);
        // $other is suspended, so $super is the last active super admin: nobody can demote it.
        $third = $this->admin('super', 'c@example.com');
        $this->actingAs($third, 'admin')->put("/admin/staff/{$super->id}", ['name' => 'Sato', 'role' => 'viewer', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->actingAs($super->fresh(), 'admin')->put("/admin/staff/{$third->id}", ['name' => 'c', 'role' => 'admin', 'status' => 'active'])->assertForbidden(); // no longer super
        $this->assertSame('super', $third->fresh()->role);
    }

    public function test_suspended_staff_is_logged_out(): void
    {
        $super = $this->admin();
        $staff = $this->admin('viewer', 'v@example.com');
        $this->actingAs($super, 'admin')->put("/admin/staff/{$staff->id}", ['name' => 'v', 'role' => 'viewer', 'status' => 'suspended'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.updated', 'subject_id' => $staff->id]);
        $this->actingAs($staff->fresh(), 'admin')->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_two_factor_reset_needs_reason_and_reverts_to_email(): void
    {
        Mail::fake();
        $super = $this->admin();
        $staff = $this->admin('accounting', 'k@example.com');
        TwoFactorSetting::create(['user_type' => 'admin', 'user_id' => $staff->id, 'method' => 'totp', 'totp_secret' => 'ABC', 'totp_confirmed_at' => now()]);
        $this->assertTrue($staff->usesTotp());

        $this->actingAs($super, 'admin')->post("/admin/staff/{$staff->id}/two-factor-reset", [])->assertSessionHasErrors('reason');
        $this->actingAs($super, 'admin')->post("/admin/staff/{$staff->id}/two-factor-reset", ['reason' => '電話で本人確認済み'])->assertSessionHasNoErrors();
        $this->assertFalse($staff->fresh()->usesTotp());
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.2fa_reset', 'reason' => '電話で本人確認済み']);

        // nothing to reset when no authenticator app is in use (e-mail, or 2FA switched off)
        $this->actingAs($super, 'admin')->post("/admin/staff/{$staff->id}/two-factor-reset", ['reason' => '再度'])->assertSessionHasErrors('reason');
        TwoFactorSetting::where('user_id', $staff->id)->update(['method' => 'off']);
        $this->actingAs($super, 'admin')->post("/admin/staff/{$staff->id}/two-factor-reset", ['reason' => '再度'])->assertSessionHasErrors('reason');
        $this->assertSame('off', TwoFactorSetting::where('user_id', $staff->id)->value('method'));
        $this->assertSame(1, AuditLog::where('action', 'staff.2fa_reset')->count());
    }
}
