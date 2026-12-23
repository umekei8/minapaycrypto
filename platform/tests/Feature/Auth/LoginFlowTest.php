<?php

namespace Tests\Feature\Auth;

use App\Mail\LoginCodeMail;
use App\Mail\SecurityNoticeMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\LoginHistory;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\TrustedBrowser;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class LoginFlowTest extends TestCase
{
    use RefreshDatabase;

    private const PW = 'correct-horse-42';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        Mail::fake();
    }

    private function merchantUser(): MerchantUser
    {
        $m = Merchant::create([
            'code' => 'M-0001', 'business_type' => 'sole', 'company' => 'Sample', 'store_name' => '喫茶みなと',
            'industry' => 'food', 'usage' => 'terminal', 'representative' => 'Rep', 'email' => 'shop@example.com',
            'phone' => '000', 'enabled_currencies' => ['BTC'],
        ]);

        return MerchantUser::create(['merchant_id' => $m->id, 'name' => 'Owner', 'email' => 'Owner@Example.com', 'password' => self::PW]);
    }

    private function admin(): AdminUser
    {
        return AdminUser::create(['name' => 'Sato', 'email' => 'sato@example.com', 'password' => self::PW, 'role' => 'super']);
    }

    /** Captures the e-mailed code. */
    private function lastCode(): string
    {
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $m) use (&$code) {
            $code = $m->code;

            return true;
        });

        return $code;
    }

    public function test_password_alone_does_not_log_in_and_email_code_does(): void
    {
        $user = $this->merchantUser();
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => self::PW])->assertRedirect('/merchant/two-factor');
        $this->assertGuest('merchant');
        $this->get('/merchant')->assertRedirect('/merchant/login');

        $this->post('/merchant/two-factor', ['code' => $this->lastCode()])->assertRedirect('/merchant');
        $this->assertAuthenticatedAs($user, 'merchant');
        $this->assertGuest('admin');
        $this->get('/merchant')->assertOk()->assertSee('喫茶みなと');
        $this->assertDatabaseHas('login_histories', ['user_type' => 'merchant', 'user_id' => $user->id, 'method' => 'email', 'result' => 'success']);
    }

    /** The merchant and agent login pages accept each other's ID and password and carry the login over. */
    public function test_login_on_the_other_portals_page_is_carried_over(): void
    {
        $merchantUser = $this->merchantUser();
        $m = $merchantUser->merchant;
        $agent = Agent::create(['code' => 'A-001', 'merchant_id' => $m->id, 'company' => 'X', 'representative' => 'X', 'email' => 'a@example.com', 'phone' => '0', 'agent_rank_id' => AgentRank::first()->id, 'business_type' => 'corp', 'status' => 'active']);
        $agentUser = AgentUser::create(['agent_id' => $agent->id, 'name' => 'A', 'email' => 'partner@example.com', 'password' => 'agent-horse-4242']);

        // merchant ID on the agent page -> merchant portal
        $res = $this->post('/agent/login', ['login' => 'M-0001', 'password' => self::PW]);
        $url = $res->headers->get('Location');
        $this->assertMatchesRegularExpression('#/merchant/login/continue/[A-Za-z0-9]{48}$#', $url);
        $this->get($url)->assertRedirect('/merchant/two-factor')->assertSessionHas('status');
        $this->post('/merchant/two-factor', ['code' => $this->lastCode()])->assertRedirect('/merchant');
        $this->assertAuthenticatedAs($merchantUser, 'merchant');
        $this->assertGuest('agent');
        $this->get($url)->assertRedirect('/merchant/login');   // one-time
        // the bar says where you are and offers the switch
        $this->get('/merchant')->assertSee('いまは「加盟店管理画面」です')->assertSee('代理店管理画面に切り替える');
        $this->post('/merchant/logout');

        // agent e-mail on the merchant page -> agent portal
        Mail::fake();
        $url = $this->post('/merchant/login', ['login' => 'partner@example.com', 'password' => 'agent-horse-4242'])->headers->get('Location');
        $this->assertMatchesRegularExpression('#/agent/login/continue/#', $url);
        $this->get($url)->assertRedirect('/agent/two-factor');
        $this->post('/agent/two-factor', ['code' => $this->lastCode()])->assertRedirect('/agent');
        $this->assertAuthenticatedAs($agentUser, 'agent');
        $this->get('/agent')->assertSee('いまは「代理店管理画面」です')->assertSee('加盟店管理画面に切り替える');

        // a wrong password on either page is still wrong; pages point to each other
        $this->post('/merchant/login', ['login' => 'partner@example.com', 'password' => 'wrong-wrong-42'])->assertSessionHasErrors('login');
        $this->get('/merchant/login')->assertSee('代理店管理画面のログインへ');
    }

    /** What a Japanese phone keyboard types: full-width letters/digits/＠, ー for -, spaces, full-width code digits. */
    public function test_phone_style_input_logs_in(): void
    {
        $user = $this->merchantUser();
        foreach (['Ｍ－０００１', 'mー0001 ', ' ｏｗｎｅｒ＠ｅｘａｍｐｌｅ．ｃｏｍ', 'Owner@Example.com '] as $login) {
            $this->post('/merchant/login', ['login' => $login, 'password' => 'ｃｏｒｒｅｃｔ－ｈｏｒｓｅ－４２ '])->assertRedirect('/merchant/two-factor');
            $this->post('/merchant/two-factor', ['code' => mb_convert_kana($this->lastCode(), 'N')])->assertRedirect('/merchant');
            $this->assertAuthenticatedAs($user, 'merchant');
            $this->post('/merchant/logout');
            Mail::fake();
            $this->travel(10)->minutes();   // past the resend wait for a new code
        }
        // a wrong password is still wrong
        $this->post('/merchant/login', ['login' => 'M-0001', 'password' => 'ｗｒｏｎｇ－ｐａｓｓｗｏｒｄ'])->assertSessionHasErrors('login');
        $this->assertGuest('merchant');
        $this->get('/merchant/login')->assertSee('autocapitalize="none"', false)->assertSee('inputmode="email"', false);
    }

    public function test_admin_and_merchant_can_turn_the_second_step_off_and_on(): void
    {
        foreach ([[$this->merchantUser(), 'merchant', 'owner@example.com'], [$this->admin(), 'admin', 'sato@example.com']] as [$user, $portal, $login]) {
            $this->actingAs($user, $portal);
            $this->post("/{$portal}/security/two-factor-off", ['current_password' => 'wrong-one-123'])->assertSessionHasErrors('current_password');
            $this->post("/{$portal}/security/two-factor-off", ['current_password' => self::PW])->assertRedirect("/{$portal}/security");
            $this->assertSame('off', $user->twoFactor()->method);
            $this->get("/{$portal}/security")->assertOk()->assertSee('2段階認証：オフ');
            Mail::assertSent(SecurityNoticeMail::class);
            $this->assertTrue(AuditLog::where('action', '2fa.turned_off')->where('actor_id', $user->id)->exists());
            $this->post("/{$portal}/logout");

            // password alone logs in
            $this->post("/{$portal}/login", ['login' => $login, 'password' => self::PW])->assertRedirect("/{$portal}");
            $this->assertAuthenticatedAs($user, $portal);
            $this->assertDatabaseHas('login_histories', ['user_type' => $portal, 'user_id' => $user->id, 'method' => 'password', 'result' => 'success']);

            // and back on: the e-mail code is asked again
            $this->post("/{$portal}/security/two-factor-on", ['current_password' => self::PW])->assertRedirect("/{$portal}/security");
            $this->post("/{$portal}/logout");
            $this->post("/{$portal}/login", ['login' => $login, 'password' => self::PW])->assertRedirect("/{$portal}/two-factor");
            $this->assertGuest($portal);
        }
    }

    public function test_agents_cannot_turn_the_second_step_off(): void
    {
        $agent = Agent::create(['code' => 'A-001', 'company' => 'X', 'representative' => 'X', 'email' => 'a@example.com', 'phone' => '0', 'agent_rank_id' => AgentRank::first()->id, 'business_type' => 'corp']);
        $user = AgentUser::create(['agent_id' => $agent->id, 'name' => 'A', 'email' => 'a@example.com', 'password' => self::PW]);
        $this->actingAs($user, 'agent')->post('/agent/security/two-factor-off', ['current_password' => self::PW])->assertNotFound();
        $this->assertFalse($user->twoFactorOff());
    }

    public function test_merchant_can_log_in_with_merchant_code(): void
    {
        $this->merchantUser();
        $this->post('/merchant/login', ['login' => 'm-0001', 'password' => self::PW])->assertRedirect('/merchant/two-factor');
    }

    public function test_wrong_password_is_rejected_and_locks_after_five_attempts(): void
    {
        $this->merchantUser();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => 'wrong'])->assertSessionHasErrors('login');
        }
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => self::PW])->assertSessionHasErrors('login');
        $this->assertGuest('merchant');
        Mail::assertNothingSent();
        $this->assertSame(1, LoginHistory::where('result', 'locked')->count());
    }

    public function test_a_merchant_account_cannot_log_in_to_admin(): void
    {
        $this->merchantUser();
        $this->post('/admin/login', ['login' => 'owner@example.com', 'password' => self::PW])->assertSessionHasErrors('login');
    }

    public function test_wrong_codes_lock_the_second_step(): void
    {
        $this->merchantUser();
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => self::PW]);
        $good = $this->lastCode();
        $bad = $good === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->post('/merchant/two-factor', ['code' => $bad])->assertSessionHasErrors('code');
        }
        $this->post('/merchant/two-factor', ['code' => $good])->assertSessionHasErrors('code');
        $this->assertGuest('merchant');
    }

    public function test_expired_email_code_is_rejected(): void
    {
        $this->merchantUser();
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => self::PW]);
        $code = $this->lastCode();
        $this->travel(11)->minutes();
        $this->post('/merchant/two-factor', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest('merchant');
    }

    public function test_trusted_browser_skips_code_for_merchants(): void
    {
        $user = $this->merchantUser();
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => self::PW]);
        $res = $this->post('/merchant/two-factor', ['code' => $this->lastCode(), 'trust_browser' => '1']);
        $cookie = $res->getCookie('mp_tb_merchant', false);
        $this->assertNotNull($cookie);
        $this->assertSame(1, TrustedBrowser::count());
        $this->assertTrue(TrustedBrowser::first()->expires_at->between(now()->addDays(29), now()->addDays(31)));

        $this->post('/merchant/logout');
        $this->assertGuest('merchant');
        Mail::fake();
        $this->withUnencryptedCookie('mp_tb_merchant', $cookie->getValue())
            ->post('/merchant/login', ['login' => 'owner@example.com', 'password' => self::PW])->assertRedirect('/merchant');
        $this->assertAuthenticatedAs($user, 'merchant');
        Mail::assertNotSent(LoginCodeMail::class);
    }

    public function test_admins_can_never_skip_the_code(): void
    {
        $this->admin();
        $this->post('/admin/login', ['login' => 'sato@example.com', 'password' => self::PW]);
        $this->get('/admin/two-factor')->assertOk()->assertDontSee('trust_browser');
        $res = $this->post('/admin/two-factor', ['code' => $this->lastCode(), 'trust_browser' => '1']);
        $this->assertNull($res->getCookie('mp_tb_admin', false));
        $this->assertSame(0, TrustedBrowser::count());
    }

    public function test_totp_setup_login_and_backup_code(): void
    {
        $user = $this->merchantUser();
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => self::PW]);
        $this->post('/merchant/two-factor', ['code' => $this->lastCode()]);

        $this->post('/merchant/security/totp', ['current_password' => 'nope'])->assertSessionHasErrors('current_password');
        $this->post('/merchant/security/totp', ['current_password' => self::PW]);
        $secret = session('totp.pending');
        $this->assertNotEmpty($secret);
        $this->get('/merchant/security')->assertOk()->assertSee('<svg', false);

        $g = new Google2FA;
        $this->post('/merchant/security/totp/confirm', ['code' => $g->getCurrentOtp($secret)])->assertSessionHas('backup.codes');
        $codes = session('backup.codes');
        $this->assertCount(10, $codes);
        $this->assertTrue($user->fresh()->usesTotp());
        $this->assertDatabaseHas('audit_logs', ['action' => '2fa.totp_enabled', 'actor_type' => 'merchant', 'actor_id' => $user->id]);
        Mail::assertSent(SecurityNoticeMail::class);

        // Next login: no e-mail is sent, the app code works, the same code cannot be replayed.
        $this->post('/merchant/logout');
        Mail::fake();
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => self::PW]);
        Mail::assertNotSent(LoginCodeMail::class);
        $this->post('/merchant/two-factor', ['code' => $codes[0]])->assertRedirect('/merchant');
        $this->assertSame(9, count($user->twoFactor()->backup_codes));

        $this->post('/merchant/logout');
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => self::PW]);
        $this->post('/merchant/two-factor', ['code' => $codes[0]])->assertSessionHasErrors('code'); // backup codes are single-use
    }

    public function test_password_change_requires_current_password_and_revokes_trusted_browsers(): void
    {
        $user = $this->merchantUser();
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => self::PW]);
        $this->post('/merchant/two-factor', ['code' => $this->lastCode(), 'trust_browser' => '1']);
        $this->assertSame(1, TrustedBrowser::count());

        $this->put('/merchant/security/password', ['current_password' => 'wrong', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])
            ->assertSessionHasErrors('current_password');
        $this->put('/merchant/security/password', ['current_password' => self::PW, 'password' => 'short1', 'password_confirmation' => 'short1'])
            ->assertSessionHasErrors('password');
        $this->put('/merchant/security/password', ['current_password' => self::PW, 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, TrustedBrowser::count());
        $this->assertSame(1, AuditLog::where('action', 'password.changed')->count());
    }

    public function test_password_reset_tokens_are_separate_per_portal(): void
    {
        $this->merchantUser();
        $this->admin();
        AdminUser::first()->update(['email' => 'owner@example.com']);
        $this->post('/merchant/forgot-password', ['email' => 'owner@example.com'])->assertSessionHas('status');
        $this->post('/admin/forgot-password', ['email' => 'owner@example.com'])->assertSessionHas('status');
        $this->assertDatabaseCount('merchant_password_reset_tokens', 1);
        $this->assertDatabaseCount('admin_password_reset_tokens', 1);
        // Unknown addresses get the same answer.
        $this->post('/agent/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHas('status');
    }

    public function test_menus_have_no_unbuilt_screens(): void
    {
        $rank = AgentRank::first();
        $agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => $rank->id, 'business_type' => 'corp', 'company' => 'サンプルリンク', 'representative' => 'R', 'email' => 'a@example.com', 'phone' => '0']);
        $user = AgentUser::create(['agent_id' => $agent->id, 'name' => 'Partner', 'email' => 'partner@example.com', 'password' => self::PW]);
        $this->actingAs($user, 'agent')->get('/agent')->assertOk()->assertSee('セキュリティ')->assertSee('代理店紹介')->assertDontSee('準備中');
        // Every admin screen is built too.
        $admin = AdminUser::create(['name' => 'a', 'email' => 'adm@example.com', 'password' => self::PW, 'role' => 'super']);
        $this->actingAs($admin, 'admin')->get('/admin')->assertOk()->assertSee('入金消込')->assertDontSee('準備中');
    }

    public function test_suspended_merchant_cannot_log_in_and_is_logged_out(): void
    {
        $user = $this->merchantUser();
        $user->merchant->update(['status' => 'suspended']);
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => self::PW])
            ->assertSessionHasErrors(['login' => 'このアカウントは現在停止中のため、ログインできません。運営にお問い合わせください。']);
        Mail::assertNothingSent();

        $user->merchant->update(['status' => 'active']);
        $this->actingAs($user->fresh(), 'merchant')->get('/merchant')->assertOk();
        $user->merchant->update(['status' => 'suspended']);
        $this->get('/merchant')->assertRedirect('/merchant/login');
        $this->assertGuest('merchant');
    }
}
