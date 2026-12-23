<?php

namespace Tests\Feature\Adversarial;

use App\Models\LoginHistory;
use App\Services\Auth\TwoFactorService;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * What people really type into the login, 2FA and password forms (phone keyboards, autocomplete,
 * copy and paste) and what attackers type. Real users get in; nothing hostile causes a 5xx or a login.
 */
class LoginInputAdversarialTest extends TestCase
{
    use PortalAccounts, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        Mail::fake();
    }

    private function logOutEverywhere(): void
    {
        foreach (['merchant', 'agent', 'admin'] as $guard) {
            auth()->guard($guard)->logout();
        }
        $this->flushSession();
        $this->travel(61)->seconds();   // past the e-mail code resend wait
    }

    /** Every way a phone or a paste can garble a correct ID still logs in, on each portal. */
    public function test_phone_keyboard_ids_log_in_on_every_portal(): void
    {
        $merchant = $this->merchantOwner();
        $agent = $this->agentOwner($merchant);
        $admin = $this->adminUser();
        $cases = [
            ['merchant', self::MERCHANT_PW, $merchant, ['Ｍ－０００１', 'mー0001', 'M‐0001', 'M−0001', 'Mｰ0001', ' M-0001 ', "M-0001\u{3000}", "M-\u{200B}0001", "\u{FEFF}M-0001", "M -\t0001",
                'OWNER@EXAMPLE.COM', 'ｏｗｎｅｒ＠ｅｘａｍｐｌｅ．ｃｏｍ', ' owner@example.com', "owner@example.com\u{200D}", 'owner ＠ example.com']],
            ['agent', self::AGENT_PW, $agent, ['Ａ－００１', 'aー001', 'a-001 ', ' A－001', 'PARTNER@example.com', 'ｐａｒｔｎｅｒ＠ｅｘａｍｐｌｅ．ｃｏｍ']],
            ['admin', self::ADMIN_PW, $admin, ['SATO@EXAMPLE.COM', 'ｓａｔｏ＠ｅｘａｍｐｌｅ．ｃｏｍ', " sato@example.com\u{3000}"]],
        ];
        foreach ($cases as [$portal, $pw, $user, $logins]) {
            foreach ($logins as $login) {
                $this->logOutEverywhere();
                Mail::fake();
                $this->post("/$portal/login", ['login' => $login, 'password' => $pw])
                    ->assertSessionHasNoErrors()->assertRedirect("/$portal/two-factor");
                $this->post("/$portal/two-factor", ['code' => $this->lastCode()])->assertRedirect("/$portal");
                $this->assertAuthenticatedAs($user, $portal);
            }
        }
    }

    /** Passwords typed on a phone: full-width, ー or － for "-", a trailing space from autocomplete. */
    public function test_phone_keyboard_passwords_log_in(): void
    {
        $user = $this->merchantOwner();
        foreach (['ｃｏｒｒｅｃｔ－ｈｏｒｓｅ－４２', 'correctーhorseー42', 'correct－horse－42', 'correct-horse-42 ', "\u{3000}correct-horse-42"] as $pw) {
            $this->logOutEverywhere();
            Mail::fake();
            $this->post('/merchant/login', ['login' => 'M-0001', 'password' => $pw])->assertSessionHasNoErrors()->assertRedirect('/merchant/two-factor');
            $this->post('/merchant/two-factor', ['code' => $this->lastCode()])->assertRedirect('/merchant');
            $this->assertAuthenticatedAs($user, 'merchant');
        }
        // …but loosening never turns a wrong password into a right one.
        foreach (['correct horse 42', 'correct_horse_42', 'CORRECT-HORSE-42', 'correct-horse-4', 'correct-horse-42x', 'correcthorse42'] as $pw) {
            $this->logOutEverywhere();
            $this->post('/merchant/login', ['login' => 'M-0001', 'password' => $pw])->assertSessionHasErrors('login');
            $this->assertGuest('merchant');
        }
    }

    /** Odd values: arrays, null bytes, huge strings, injections. Always a form error, never a 5xx or a login. */
    public function test_hostile_login_values_are_refused_cleanly(): void
    {
        $this->merchantOwner();
        $long = str_repeat('Ａ', 5000);
        $values = [['M-0001'], ['a' => ['b' => 'c']], "M-00\x0001", "M-0001' OR '1'='1", "owner@example.com'--", '<script>alert(1)</script>', $long, '', '   ', "\u{200B}", null, 12345, true];
        foreach ($values as $i => $v) {
            foreach (['login' => ['login' => $v, 'password' => self::MERCHANT_PW], 'password' => ['login' => 'M-0001', 'password' => $v]] as $field => $body) {
                $this->logOutEverywhere();
                $r = $this->post('/merchant/login', $body);
                $this->assertLessThan(500, $r->getStatusCode(), "#$i $field ".mb_substr((string) $r->getContent(), 0, 300));
                $this->assertTrue(session()->has('errors'), "#$i $field: no form error ({$r->getStatusCode()} {$r->headers->get('Location')})");
                $this->assertGuest('merchant');
            }
        }
        Mail::assertNothingSent();
        // The typed value comes back escaped, not as markup.
        $this->logOutEverywhere();
        $this->from('/merchant/login')->post('/merchant/login', ['login' => '<script>alert(1)</script>', 'password' => 'x']);
        $this->get('/merchant/login')->assertOk()->assertDontSee('<script>alert(1)</script>', false);
        // A failed login stores at most 250 characters of what was typed.
        $this->assertLessThanOrEqual(250, LoginHistory::query()->get()->max(fn ($h) => mb_strlen((string) $h->email)));
    }

    /** The confirmation code as a phone types it: full-width digits, spaces; backup codes with ー or in capitals. */
    public function test_two_factor_codes_typed_on_a_phone(): void
    {
        $user = $this->merchantOwner();
        foreach ([fn ($c) => mb_convert_kana($c, 'N'), fn ($c) => ' '.$c.' ', fn ($c) => substr($c, 0, 3).' '.substr($c, 3), fn ($c) => mb_convert_kana(substr($c, 0, 3), 'N')."\u{3000}".substr($c, 3)] as $i => $garble) {
            $this->logOutEverywhere();
            Mail::fake();
            $this->post('/merchant/login', ['login' => 'M-0001', 'password' => self::MERCHANT_PW]);
            $this->post('/merchant/two-factor', ['code' => $garble($this->lastCode())])->assertSessionHasNoErrors()->assertRedirect('/merchant');
            $this->assertAuthenticatedAs($user, 'merchant', "garble #$i");
        }
        // Backup codes (xxxxx-xxxxx): upper case, full-width, ー instead of -, no dash at all.
        $codes = app(TwoFactorService::class)->issueBackupCodes($user);
        $user->twoFactor()->update(['method' => 'totp', 'totp_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'totp_confirmed_at' => now()]);
        $forms = [fn ($c) => strtoupper($c), fn ($c) => mb_convert_kana(str_replace('-', 'ー', $c), 'R'), fn ($c) => str_replace('-', '', $c), fn ($c) => ' '.str_replace('-', ' ', $c)];
        foreach ($forms as $i => $form) {
            $this->logOutEverywhere();
            $this->post('/merchant/login', ['login' => 'M-0001', 'password' => self::MERCHANT_PW])->assertRedirect('/merchant/two-factor');
            $this->post('/merchant/two-factor', ['code' => $form($codes[$i])])->assertSessionHasNoErrors()->assertRedirect('/merchant');
            $this->assertAuthenticatedAs($user, 'merchant', "backup form #$i");
            // Each backup code works once.
            $this->logOutEverywhere();
            $this->post('/merchant/login', ['login' => 'M-0001', 'password' => self::MERCHANT_PW]);
            $this->post('/merchant/two-factor', ['code' => $codes[$i]])->assertSessionHasErrors('code');
            $this->assertGuest('merchant');
            app(TwoFactorService::class)->isLocked($user) && $this->travel(16)->minutes();
        }
    }

    public function test_hostile_two_factor_codes_are_refused_cleanly(): void
    {
        $this->merchantOwner();
        $this->post('/merchant/login', ['login' => 'M-0001', 'password' => self::MERCHANT_PW]);
        $good = $this->lastCode();
        foreach ([[$good], ['x' => $good], substr($good, 0, 3)."\0".substr($good, 3), str_repeat('1', 33), "' OR 1=1--", '', null] as $i => $bad) {
            $r = $this->post('/merchant/two-factor', ['code' => $bad]);
            $this->assertLessThan(500, $r->getStatusCode(), "#$i");
            $this->assertTrue(session()->has('errors'), "#$i: no form error ({$r->getStatusCode()} {$r->headers->get('Location')})");
            $this->assertGuest('merchant');
        }
    }

    /** Forgot-password: an address typed on a phone still gets the mail; the answer never reveals accounts. */
    public function test_forgot_password_accepts_phone_typed_addresses(): void
    {
        $user = $this->merchantOwner();
        foreach (['ＯＷＮＥＲ＠ｅｘａｍｐｌｅ．ｃｏｍ', ' Owner@Example.com ', "owner@example.com\u{3000}", 'owner＠example.com'] as $i => $email) {
            DB::table('merchant_password_reset_tokens')->delete();
            $this->from('/merchant/forgot-password')->post('/merchant/forgot-password', ['email' => $email])
                ->assertSessionHasNoErrors()->assertSessionHas('status');
            $this->assertSame(1, DB::table('merchant_password_reset_tokens')->where('email', $user->email)->count(), "#$i $email");
            $this->travel(2)->minutes();   // past the broker's resend throttle
        }
        // Unknown, hostile and odd values: same neutral answer or a form error, never a 5xx.
        foreach (['nobody@example.com', ['owner@example.com'], "owner@example.com\0", str_repeat('a', 300).'@example.com', "a@b.c\r\nBcc: x@y.z", '<script>@x.y'] as $i => $bad) {
            $this->travel(61)->seconds();   // past the per-minute route limit
            $r = $this->from('/merchant/forgot-password')->post('/merchant/forgot-password', ['email' => $bad]);
            $this->assertLessThan(500, $r->getStatusCode(), "bad #$i");
            $r->assertRedirect('/merchant/forgot-password');
        }
    }

    /** The reset / invitation form: the address may be retyped on a phone; a full-width password is stored as meant. */
    public function test_reset_password_form_under_phone_and_hostile_input(): void
    {
        $user = $this->merchantOwner();
        $token = Password::broker('merchant_users')->createToken($user);
        $this->post('/merchant/reset-password', ['token' => $token, 'email' => 'ＯＷＮＥＲ＠ＥＸＡＭＰＬＥ．ＣＯＭ ',
            'password' => 'ｎｅｗ－ｐａｓｓｗｏｒｄ－９９', 'password_confirmation' => 'ｎｅｗ－ｐａｓｓｗｏｒｄ－９９'])
            ->assertSessionHasNoErrors()->assertRedirect('/merchant/login');
        // Stored as the half-width password the person meant, so the PC keyboard works too.
        $this->assertTrue(Hash::check('new-password-99', $user->fresh()->password));
        $this->post('/merchant/login', ['login' => 'M-0001', 'password' => 'new-password-99'])->assertRedirect('/merchant/two-factor');
        $this->logOutEverywhere();

        // Replaying the used token, a token of another portal, arrays and junk: refused, never a 5xx.
        $agentToken = Password::broker('agent_users')->createToken($this->agentOwner($user));
        foreach ([
            ['token' => $token, 'email' => 'owner@example.com'], ['token' => $agentToken, 'email' => 'partner@example.com'],
            ['token' => [$token], 'email' => 'owner@example.com'], ['token' => 'x', 'email' => ['owner@example.com']],
            ['token' => "x\0", 'email' => 'owner@example.com'], ['token' => str_repeat('x', 5000), 'email' => 'owner@example.com'],
        ] as $i => $body) {
            $r = $this->post('/merchant/reset-password', $body + ['password' => 'other-password-77', 'password_confirmation' => 'other-password-77']);
            $this->assertLessThan(500, $r->getStatusCode(), "#$i");
            $r->assertSessionHasErrors();
        }
        $this->assertTrue(Hash::check('new-password-99', $user->fresh()->password));
        // The reset page escapes whatever is in its query string.
        $this->get('/merchant/reset-password/abc?email='.urlencode('"><script>alert(1)</script>'))->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }
}
