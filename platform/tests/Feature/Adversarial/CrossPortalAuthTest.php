<?php

namespace Tests\Feature\Adversarial;

use App\Models\LoginHistory;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The merchant and agent portals log each other's users in (carry-over). These tests attack the seams:
 * locks shared across both pages, one-time carry-over links, suspended accounts, sessions, redirects.
 */
class CrossPortalAuthTest extends TestCase
{
    use PortalAccounts, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        Mail::fake();
    }

    /** A carry-over link for the agent login, issued from the merchant login page. */
    private function carryToAgent(string $login = 'partner@example.com', string $password = self::AGENT_PW): string
    {
        $url = (string) $this->from('/merchant/login')->post('/merchant/login', ['login' => $login, 'password' => $password])->headers->get('Location');
        $this->assertMatchesRegularExpression('#/agent/login/continue/[A-Za-z0-9]{48}$#', $url);

        return $url;
    }

    /** Five wrong passwords lock the account; the other portal's login page must not be a way around the lock. */
    public function test_a_locked_account_cannot_be_reached_through_the_other_portals_page(): void
    {
        $agent = $this->agentOwner($this->merchantOwner());
        for ($i = 0; $i < 5; $i++) {
            $this->from('/agent/login')->post('/agent/login', ['login' => 'partner@example.com', 'password' => "wrong-$i"])->assertSessionHasErrors('login');
        }
        $this->from('/agent/login')->post('/agent/login', ['login' => 'partner@example.com', 'password' => self::AGENT_PW])->assertSessionHasErrors('login');
        // The right password on the merchant page must not carry the locked agent login over.
        $r = $this->from('/merchant/login')->post('/merchant/login', ['login' => 'partner@example.com', 'password' => self::AGENT_PW]);
        $this->assertStringNotContainsString('/continue/', (string) $r->headers->get('Location'));
        $r->assertSessionHasErrors('login');
        $this->assertGuest('agent');
        Mail::assertNothingSent();
        // Same through the agent code.
        $r = $this->from('/merchant/login')->post('/merchant/login', ['login' => 'A-001', 'password' => self::AGENT_PW]);
        $this->assertStringNotContainsString('/continue/', (string) $r->headers->get('Location'));

        // After the lock time it works again, from either page.
        $this->travel(16)->minutes();
        $this->get($this->carryToAgent())->assertRedirect('/agent/two-factor');
        $this->post('/agent/two-factor', ['code' => $this->lastCode()])->assertRedirect('/agent');
        $this->assertAuthenticatedAs($agent, 'agent');
    }

    /** An attacker alternating the two login pages gets no more guesses than on one page. */
    public function test_alternating_portals_does_not_double_the_guesses(): void
    {
        $this->agentOwner($this->merchantOwner());
        $pages = ['/merchant/login', '/agent/login'];
        for ($i = 0; $i < 6; $i++) {
            $this->from($pages[$i % 2])->post($pages[$i % 2], ['login' => 'A-001', 'password' => "guess-$i"])->assertSessionHasErrors('login');
        }
        foreach ($pages as $page) {
            $r = $this->from($page)->post($page, ['login' => 'A-001', 'password' => self::AGENT_PW]);
            $this->assertStringNotContainsString('/continue/', (string) $r->headers->get('Location'), $page);
            $this->assertStringNotContainsString('two-factor', (string) $r->headers->get('Location'), $page);
            $r->assertSessionHasErrors('login');
        }
        $this->assertSame(3, LoginHistory::where('result', 'locked')->count());   // the sixth guess and both real tries
        $this->assertGuest('agent');
    }

    /** Carry-over links are one-time, bound to their portal and short-lived. */
    public function test_carry_over_links_cannot_be_replayed_redirected_or_kept(): void
    {
        $this->agentOwner($this->merchantOwner());
        $url = $this->carryToAgent();
        $token = substr($url, -48);
        // Used on the wrong portal: refused (and burnt).
        $this->get('/merchant/login/continue/'.$token)->assertRedirect('/merchant/login')->assertSessionHasErrors('login');
        $this->assertGuest('merchant');
        $this->get($url)->assertRedirect('/agent/login');
        $this->assertNull(session('login.pending'));

        // Replayed after use.
        $url = $this->carryToAgent();
        $this->get($url)->assertRedirect('/agent/two-factor');
        $this->flushSession();
        $this->get($url)->assertRedirect('/agent/login');
        $this->assertNull(session('login.pending'));

        // Kept longer than a minute.
        $this->travel(61)->seconds();
        $url = $this->carryToAgent();
        $this->travel(61)->seconds();
        $this->get($url)->assertRedirect('/agent/login');

        // Guessed or malformed tokens: no route or a refusal, never a 5xx.
        foreach ([str_repeat('a', 48), str_repeat('a', 47), str_repeat('a', 49), str_repeat('%00', 16), '../../admin'] as $bad) {
            $code = $this->get('/agent/login/continue/'.$bad)->getStatusCode();
            $this->assertContains($code, [302, 404], $bad);
        }
        $this->assertGuest('agent');
        // The carry-over always points at our own host.
        $this->travel(61)->seconds();
        $this->assertStringStartsWith(rtrim(config('app.url'), '/').'/agent/', $this->carryToAgent());
    }

    /** An account suspended between the password and the carry-over link does not get in. */
    public function test_carry_over_across_a_suspension(): void
    {
        $agentUser = $this->agentOwner($this->merchantOwner());
        $url = $this->carryToAgent();
        $agentUser->agent->update(['status' => 'suspended']);
        $this->get($url)->assertRedirect('/agent/login');
        $this->assertNull(session('login.pending'));
        // A suspended agent's password on the merchant page is not carried over either, and says nothing new.
        $this->travel(61)->seconds();
        $r = $this->from('/merchant/login')->post('/merchant/login', ['login' => 'partner@example.com', 'password' => self::AGENT_PW]);
        $this->assertStringNotContainsString('/continue/', (string) $r->headers->get('Location'));
        $r->assertSessionHasErrors('login');
        Mail::assertNothingSent();
    }

    /** The session id changes at login (no fixation), and the pending second step expires. */
    public function test_session_is_renewed_at_login_and_pending_logins_expire(): void
    {
        $user = $this->merchantOwner();
        $this->get('/merchant/login');
        $before = session()->getId();
        $this->from('/merchant/login')->post('/merchant/login', ['login' => 'M-0001', 'password' => self::MERCHANT_PW]);
        $this->post('/merchant/two-factor', ['code' => $this->lastCode()])->assertRedirect('/merchant');
        $this->assertAuthenticatedAs($user, 'merchant');
        $this->assertNotSame($before, session()->getId());

        // A pending login cannot be finished after 15 minutes, nor on another portal's second step.
        $this->post('/merchant/logout');
        $this->travel(2)->minutes();
        Mail::fake();
        $this->from('/merchant/login')->post('/merchant/login', ['login' => 'M-0001', 'password' => self::MERCHANT_PW])->assertRedirect('/merchant/two-factor');
        $code = $this->lastCode();
        $this->post('/agent/two-factor', ['code' => $code])->assertRedirect('/agent/login');
        $this->post('/admin/two-factor', ['code' => $code])->assertRedirect('/admin/login');
        $this->assertGuest('agent');
        $this->assertGuest('admin');
        $this->travel(16)->minutes();
        $this->get('/merchant/two-factor')->assertRedirect('/merchant/login');
        $this->post('/merchant/two-factor', ['code' => $code])->assertRedirect('/merchant/login');
        $this->post('/merchant/two-factor/resend')->assertRedirect('/merchant/login');
        $this->assertGuest('merchant');
    }

    /** Logging out of one portal keeps the other one logged in. */
    public function test_logout_of_one_portal_keeps_the_other(): void
    {
        $merchantUser = $this->merchantOwner();
        $agentUser = $this->agentOwner($merchantUser);
        $this->from('/merchant/login')->post('/merchant/login', ['login' => 'M-0001', 'password' => self::MERCHANT_PW]);
        $this->post('/merchant/two-factor', ['code' => $this->lastCode()])->assertRedirect('/merchant');
        Mail::fake();
        $this->from('/agent/login')->post('/agent/login', ['login' => 'A-001', 'password' => self::AGENT_PW]);
        $this->post('/agent/two-factor', ['code' => $this->lastCode()])->assertRedirect('/agent');
        $this->assertAuthenticatedAs($merchantUser, 'merchant');
        $this->assertAuthenticatedAs($agentUser, 'agent');

        $this->post('/agent/logout')->assertRedirect('/agent/login');
        $this->get('/agent')->assertRedirect('/agent/login');
        $this->get('/merchant')->assertOk();
    }

    /** After login, a page remembered from another portal is not where the user lands. */
    public function test_a_remembered_page_of_the_other_portal_is_not_followed(): void
    {
        $merchantUser = $this->merchantOwner();
        // Opened an agent page first (not logged in there), then logged in as a merchant.
        $this->get('/agent/payments')->assertRedirect('/agent/login');
        $this->from('/merchant/login')->post('/merchant/login', ['login' => 'M-0001', 'password' => self::MERCHANT_PW]);
        $this->post('/merchant/two-factor', ['code' => $this->lastCode()])->assertRedirect('/merchant');
        $this->assertAuthenticatedAs($merchantUser, 'merchant');
        $this->post('/merchant/logout');

        // A remembered page of the same portal is still where the user lands.
        $this->travel(2)->minutes();
        Mail::fake();
        $this->get('/merchant/payments')->assertRedirect('/merchant/login');
        $this->from('/merchant/login')->post('/merchant/login', ['login' => 'M-0001', 'password' => self::MERCHANT_PW]);
        $this->post('/merchant/two-factor', ['code' => $this->lastCode()])->assertRedirect('/merchant/payments');
    }

    /** Admin login is never reached through a carry-over, and merchant credentials do not open admin. */
    public function test_admin_is_not_part_of_the_carry_over(): void
    {
        $this->merchantOwner();
        $this->adminUser();
        $r = $this->from('/admin/login')->post('/admin/login', ['login' => 'owner@example.com', 'password' => self::MERCHANT_PW]);
        $r->assertSessionHasErrors('login');
        $this->assertStringNotContainsString('/continue/', (string) $r->headers->get('Location'));
        $r = $this->from('/merchant/login')->post('/merchant/login', ['login' => 'sato@example.com', 'password' => self::ADMIN_PW]);
        $r->assertSessionHasErrors('login');
        $this->assertStringNotContainsString('/continue/', (string) $r->headers->get('Location'));
        $this->assertGuest('admin');
    }

    /** Merchant <-> agent hand-over links: one-time, refused for suspended agents, and the refusal is shown. */
    public function test_sso_hand_over_links_are_one_time_and_explain_a_refusal(): void
    {
        $merchantUser = $this->merchantOwner();
        $agentUser = $this->agentOwner($merchantUser);
        $put = function (array $data): string {
            $token = Str::random(48);
            Cache::put('agent-sso:'.hash('sha256', $token), $data, 60);

            return $token;
        };
        $token = $put(['agent_user_id' => $agentUser->id, 'merchant_user_id' => $merchantUser->id, 'to' => 'agent.dashboard']);
        $this->get('/agent/sso/'.$token)->assertRedirect('/agent');
        $this->assertAuthenticatedAs($agentUser, 'agent');
        $this->post('/agent/logout');
        // Replayed: back to the login page, which says why.
        $this->get('/agent/sso/'.$token)->assertRedirect('/agent/login');
        $this->get('/agent/login')->assertSee('リンクの有効期限が切れました');
        $this->assertGuest('agent');
        // A forged target route or a suspended agent: refused.
        $this->get('/agent/sso/'.$put(['agent_user_id' => $agentUser->id, 'merchant_user_id' => $merchantUser->id, 'to' => 'admin.dashboard']))->assertRedirect('/agent/login');
        $agentUser->agent->update(['status' => 'suspended']);
        $this->get('/agent/sso/'.$put(['agent_user_id' => $agentUser->id, 'merchant_user_id' => $merchantUser->id, 'to' => 'agent.dashboard']))->assertRedirect('/agent/login');
        $this->assertGuest('agent');
        // The other direction, with a token never issued: refused with the reason shown.
        $this->get('/merchant/from-agent/'.Str::random(48))->assertRedirect('/merchant/login');
        $this->get('/merchant/login')->assertSee('リンクの有効期限が切れました');
        $this->assertGuest('merchant');
        // Same for the operator's read-only view link.
        $this->get('/merchant/view-as/'.Str::random(48))->assertRedirect('/merchant/login');
        $this->get('/merchant/login')->assertSee('管理画面の加盟店詳細から');
        $this->assertGuest('merchant');
    }
}
