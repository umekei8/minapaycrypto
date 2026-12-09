<?php

namespace Tests\Feature\Http;

use App\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class FormRequestsTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private const H = ['X-MP-Form' => '1'];

    public function test_background_forms_get_json_instead_of_redirects(): void
    {
        $this->setUpMerchant();
        $owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'o', 'email' => 'owner@example.com', 'password' => 'correct-horse-42']);
        $staff = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 's', 'email' => 'staff@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);

        // validation: every message, keyed by field; nothing is left in the session for the next page
        $this->actingAs($owner, 'merchant')->from('/merchant/settings')
            ->put('/merchant/settings/notifications', ['notify_email' => 'bad', 'notify_level' => 'x'], self::H)
            ->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['notify_email', 'notify_level']]);
        $this->get('/merchant/settings')->assertOk()->assertDontSee('notify_level の値');
        $this->assertFalse(session()->has('errors'));

        // errors added by the controller (withErrors) come back the same way
        $this->actingAs($owner, 'merchant')->from('/merchant/settings')
            ->post('/merchant/profile/change', ['reason' => 'x'], self::H)->assertStatus(422)->assertJsonStructure(['errors']);

        // success: where to go; the flashed message waits for that page
        $this->actingAs($owner, 'merchant')->from('/merchant/settings')
            ->put('/merchant/settings/notifications', ['notify_level' => 'all'], self::H)
            ->assertOk()->assertJson(['redirect' => url('/merchant/settings')]);
        $this->get('/merchant/settings')->assertSee('通知の設定を保存しました。');

        // an HTTP error carries its message
        $this->actingAs($staff, 'merchant')->put('/merchant/settings/notifications', ['notify_level' => 'all'], self::H)
            ->assertForbidden()->assertJson(['message' => '設定の変更は、オーナー権限のユーザーだけが行えます。']);

        // without the header nothing changes
        $this->actingAs($owner, 'merchant')->from('/merchant/settings')
            ->put('/merchant/settings/notifications', ['notify_level' => 'x'])->assertRedirect('/merchant/settings')->assertSessionHasErrors('notify_level');
    }
}
