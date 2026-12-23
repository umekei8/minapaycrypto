<?php

namespace Tests\Feature\Admin;

use App\Mail\LoginEmailChangedMail;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class MerchantLoginEmailTest extends TestCase
{
    use PaymentFixtures;
    use RefreshDatabase;

    private AdminUser $admin;

    private MerchantUser $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMerchant();
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'old@shop.example', 'password' => 'correct-horse-42']);
        $this->admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
    }

    private function change(array $data, ?MerchantUser $user = null)
    {
        return $this->actingAs($this->admin, 'admin')->from("/admin/merchants/{$this->merchant->id}")
            ->put("/admin/merchants/{$this->merchant->id}/users/".($user ?? $this->owner)->id.'/email', $data);
    }

    public function test_operator_changes_the_login_email_and_both_addresses_are_told(): void
    {
        Mail::fake();
        $this->actingAs($this->admin, 'admin')->get("/admin/merchants/{$this->merchant->id}")->assertOk()->assertSee('ログイン用メールアドレスを変更');

        $this->change(['email' => ' New@Shop.Example ', 'reason' => '本人から電話で依頼'])
            ->assertRedirect("/admin/merchants/{$this->merchant->id}")->assertSessionHasNoErrors();
        $u = $this->owner->fresh();
        $this->assertSame('new@shop.example', $u->email);
        $this->assertTrue(Hash::check('correct-horse-42', $u->password));
        $log = AuditLog::where('action', 'merchant.login_email_changed')->sole();
        $this->assertSame(['email' => 'old@shop.example'], $log->before);
        $this->assertSame(['email' => 'new@shop.example'], $log->after);
        Mail::assertSent(LoginEmailChangedMail::class, fn ($m) => $m->hasTo('new@shop.example') && $m->variant() === 'new');
        Mail::assertSent(LoginEmailChangedMail::class, fn ($m) => $m->hasTo('old@shop.example') && $m->variant() === 'old');
        $this->actingAs($this->admin, 'admin')->get("/admin/merchants/{$this->merchant->id}")->assertSee('ログイン用メールアドレスを変更');

        // The previous address is free again: a new account can be given it.
        $other = Merchant::create($this->merchant->only(['business_type', 'company', 'industry', 'usage', 'representative', 'email', 'phone', 'enabled_currencies'])
            + ['code' => 'M-0002', 'store_name' => '別の店']);
        $staff = MerchantUser::create(['merchant_id' => $other->id, 'name' => '佐藤', 'email' => 'x@shop.example', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $this->actingAs($this->admin, 'admin')->put("/admin/merchants/{$other->id}/users/{$staff->id}/email", ['email' => 'old@shop.example', 'reason' => '移行'])
            ->assertSessionHasNoErrors();
        $this->assertSame('old@shop.example', $staff->fresh()->email);
    }

    public function test_duplicates_and_bad_input_are_refused(): void
    {
        Mail::fake();
        $other = Merchant::create($this->merchant->only(['business_type', 'company', 'industry', 'usage', 'representative', 'email', 'phone', 'enabled_currencies'])
            + ['code' => 'M-0002', 'store_name' => '別の店']);
        $taken = MerchantUser::create(['merchant_id' => $other->id, 'name' => '佐藤', 'email' => 'taken@shop.example', 'password' => 'correct-horse-42']);

        $this->change(['email' => 'TAKEN@shop.example', 'reason' => 'x'])->assertSessionHasErrors('email');
        $this->change(['email' => 'old@shop.example', 'reason' => 'x'])->assertSessionHasErrors('email');
        $this->change(['email' => 'not-an-email', 'reason' => 'x'])->assertSessionHasErrors('email');
        $this->change(['email' => 'new@shop.example', 'reason' => ''])->assertSessionHasErrors('reason');
        // A user of another merchant cannot be reached through this merchant.
        $this->change(['email' => 'new@shop.example', 'reason' => 'x'], $taken)->assertNotFound();
        $this->assertSame('old@shop.example', $this->owner->fresh()->email);
        Mail::assertNothingSent();

        // Read-only staff cannot change it.
        $viewer = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->put("/admin/merchants/{$this->merchant->id}/users/{$this->owner->id}/email", ['email' => 'new@shop.example', 'reason' => 'x'])
            ->assertForbidden();
    }
}
