<?php

namespace Tests\Feature\Adversarial;

use App\Models\AgentApplication;
use App\Models\AgentRank;
use App\Models\TermsVersion;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Logged-in forms that ask again for the password or a code, and the merchant portal's agent application:
 * phone keyboard input and forged values.
 */
class PortalFormsAdversarialTest extends TestCase
{
    use PortalAccounts, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        Mail::fake();
    }

    /** A closed rank (L1) or a made-up one cannot be requested from the merchant portal either. */
    public function test_merchant_portal_agent_application_refuses_a_closed_rank(): void
    {
        $user = $this->merchantOwner();
        $l1 = AgentRank::where('code', 'L1')->firstOrFail();
        $this->actingAs($user, 'merchant')->get('/merchant/agent')->assertOk()->assertDontSee('<option value="'.$l1->id.'" ', false);
        foreach ([$l1->id, (string) $l1->id, 999999, 'L1', [$l1->id]] as $rank) {
            $r = $this->actingAs($user, 'merchant')->from('/merchant/agent')->post('/merchant/agent', [
                'agent_rank_id' => $rank, 'consent' => '1', 'consent_read' => '1', 'terms_version' => (string) TermsVersion::current('agent')->id,
            ]);
            $this->assertLessThan(500, $r->getStatusCode(), json_encode($rank));
            $r->assertSessionHasErrors('agent_rank_id');
        }
        $this->assertSame(0, AgentApplication::count());
    }

    /** Changing the password on a phone: the current password typed full-width is the current password. */
    public function test_security_forms_take_a_phone_typed_current_password(): void
    {
        $user = $this->merchantOwner();
        $r = $this->actingAs($user, 'merchant')->from('/merchant/security')->put('/merchant/security/password', [
            'current_password' => 'ｃｏｒｒｅｃｔ－ｈｏｒｓｅ－４２', 'password' => 'brand-new-pass-77', 'password_confirmation' => 'brand-new-pass-77',
        ]);
        $r->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('brand-new-pass-77', $user->fresh()->password));
    }

    /** Hostile values in the security forms: a form error, never a 5xx, and nothing changes. */
    public function test_security_forms_under_hostile_input(): void
    {
        $user = $this->merchantOwner();
        $before = $user->password;
        foreach ([['current_password' => ['x']], ['current_password' => "\0"], ['current_password' => str_repeat('a', 10000)], ['password' => ['a']], ['code' => ['1']]] as $i => $over) {
            $r = $this->actingAs($user, 'merchant')->from('/merchant/security')->put('/merchant/security/password', $over + [
                'current_password' => self::MERCHANT_PW, 'password' => 'brand-new-pass-77', 'password_confirmation' => 'brand-new-pass-77',
            ]);
            $this->assertLessThan(500, $r->getStatusCode(), "#$i");
            if (! isset($over['code'])) {
                $r->assertSessionHasErrors();
                $this->assertSame($before, $user->fresh()->password, "#$i");
            }
        }
        foreach (['/merchant/security/two-factor-off', '/merchant/security/totp/confirm', '/merchant/security/backup-codes'] as $url) {
            $r = $this->actingAs($user, 'merchant')->from('/merchant/security')->post($url, ['current_password' => ['x'], 'code' => ['1']]);
            $this->assertLessThan(500, $r->getStatusCode(), $url);
        }
    }
}
