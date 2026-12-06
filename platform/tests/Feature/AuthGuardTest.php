<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Merchant;
use App\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AuthGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_portal_has_an_isolated_guard(): void
    {
        $admin = AdminUser::create(['name' => 'Sato', 'email' => 'sato@example.com', 'password' => 'secret-password', 'role' => 'super']);
        $merchant = Merchant::create([
            'code' => 'M-0001', 'business_type' => 'sole', 'company' => 'Sample', 'store_name' => '喫茶みなと',
            'industry' => 'food', 'usage' => 'terminal', 'representative' => 'Rep', 'email' => 'shop@example.com',
            'phone' => '000', 'enabled_currencies' => ['BTC', 'XRP'],
        ]);
        $user = MerchantUser::create(['merchant_id' => $merchant->id, 'name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'secret-password']);

        $this->assertTrue(Auth::guard('admin')->attempt(['email' => 'sato@example.com', 'password' => 'secret-password']));
        $this->assertFalse(Auth::guard('merchant')->check());
        $this->assertFalse(Auth::guard('merchant')->attempt(['email' => 'sato@example.com', 'password' => 'secret-password']));
        $this->assertTrue(Auth::guard('merchant')->attempt(['email' => 'owner@example.com', 'password' => 'secret-password']));
        $this->assertSame($merchant->id, Auth::guard('merchant')->user()->merchant->id);
        $this->assertNotSame('secret-password', $user->fresh()->password); // stored hashed
    }

    public function test_bank_account_is_encrypted_at_rest(): void
    {
        $m = Merchant::create([
            'code' => 'M-0002', 'business_type' => 'corp', 'company' => 'C', 'store_name' => 'S', 'industry' => 'retail',
            'usage' => 'online', 'representative' => 'R', 'email' => 'e@example.com', 'phone' => '0',
            'enabled_currencies' => ['ETH'], 'bank_account' => ['bank' => 'Sample Bank', 'number' => '1234567'],
        ]);
        $raw = \DB::table('merchants')->where('id', $m->id)->value('bank_account');
        $this->assertStringNotContainsString('1234567', $raw);
        $this->assertSame('1234567', $m->fresh()->bank_account['number']);
    }
}
