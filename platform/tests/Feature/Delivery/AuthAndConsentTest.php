<?php

namespace Tests\Feature\Delivery;

use App\Mail\LoginCodeMail;
use App\Models\AgentApplication;
use App\Models\AgentRank;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\MerchantUser;
use App\Models\TermsVersion;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Second login step (resend, lock, replay) and terms that must be read before agreeing. */
class AuthAndConsentTest extends TestCase
{
    use RefreshDatabase;

    private const PW = 'correct-horse-42';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);
        $this->seed(MasterSeeder::class);
        Mail::fake();
        Storage::fake('local');
    }

    private function merchantUser(): MerchantUser
    {
        $m = Merchant::create(['code' => 'M-0001', 'business_type' => 'sole', 'company' => 'Sample', 'store_name' => '喫茶みなと', 'industry' => 'food',
            'usage' => 'terminal', 'representative' => 'Rep', 'email' => 'shop@example.com', 'phone' => '000', 'enabled_currencies' => ['BTC']]);

        return MerchantUser::create(['merchant_id' => $m->id, 'name' => 'Owner', 'email' => 'owner@example.com', 'password' => self::PW]);
    }

    /** @return list<string> the e-mailed codes, oldest first */
    private function codes(): array
    {
        return Mail::sent(LoginCodeMail::class)->map(fn (LoginCodeMail $m) => $m->code)->values()->all();
    }

    private function login(): void
    {
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => self::PW])->assertRedirect('/merchant/two-factor');
    }

    /** 確認コードの再送は60秒間できず、再送後は前のコードが使えなくなる */
    public function test_resend_waits_a_minute_and_replaces_the_old_code(): void
    {
        $this->merchantUser();
        $this->login();
        $this->post('/merchant/two-factor/resend')->assertRedirect('/merchant/two-factor')->assertSessionHas('status', fn ($s) => str_contains($s, '秒後'));
        $this->assertCount(1, $this->codes());
        $this->travel(61)->seconds();
        $this->post('/merchant/two-factor/resend')->assertSessionHas('status', fn ($s) => str_contains($s, '送りました'));
        [$old, $new] = $this->codes();
        if ($old !== $new) {
            $this->post('/merchant/two-factor', ['code' => $old])->assertSessionHasErrors('code');
        }
        $this->post('/merchant/two-factor', ['code' => $new])->assertRedirect('/merchant');
        $this->assertAuthenticated('merchant');
    }

    /** 5回間違えると15分間ロックされ、正しいコードやパスワードの再入力でも解除されず、15分後に解除される */
    public function test_lock_lasts_fifteen_minutes_and_survives_a_new_login(): void
    {
        $this->merchantUser();
        $this->login();
        $good = $this->codes()[0];
        $bad = $good === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->post('/merchant/two-factor', ['code' => $bad])->assertSessionHasErrors('code');
        }
        $this->post('/merchant/two-factor', ['code' => $good])->assertSessionHasErrors('code');
        $this->travel(2)->minutes();
        $this->login();   // logging in again does not lift the lock
        $codes = $this->codes();
        $this->post('/merchant/two-factor', ['code' => end($codes)])->assertSessionHasErrors('code');
        $this->assertGuest('merchant');
        $this->travel(14)->minutes();
        $this->login();
        $codes = $this->codes();
        $this->post('/merchant/two-factor', ['code' => end($codes)])->assertRedirect('/merchant');
    }

    /** 一度使った確認コードはログアウト後に再利用（リプレイ）できない */
    public function test_a_used_code_cannot_be_replayed(): void
    {
        $this->merchantUser();
        $this->login();
        $code = $this->codes()[0];
        $this->post('/merchant/two-factor', ['code' => $code])->assertRedirect('/merchant');
        $this->post('/merchant/logout');
        $this->travel(61)->seconds();
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => self::PW]);
        $codes = $this->codes();
        if (end($codes) !== $code) {
            $this->post('/merchant/two-factor', ['code' => $code])->assertSessionHasErrors('code');
            $this->assertGuest('merchant');
        }
    }

    /** 加盟店ログインの途中状態で管理画面の確認コード画面を使っても、管理画面にはログインできない */
    public function test_a_pending_merchant_login_cannot_finish_on_the_admin_portal(): void
    {
        $this->merchantUser();
        $this->login();
        $this->post('/admin/two-factor', ['code' => $this->codes()[0]])->assertRedirect('/admin/login');
        $this->assertGuest('admin');
        $this->assertGuest('merchant');
    }

    /** パスワード入力から15分を過ぎると、確認コードが正しくてもログインをやり直す必要がある */
    public function test_the_second_step_expires_with_the_pending_login(): void
    {
        $this->merchantUser();
        $this->login();
        $code = $this->codes()[0];
        $this->travel(16)->minutes();
        $this->post('/merchant/two-factor', ['code' => $code])->assertRedirect('/merchant/login');
        $this->assertGuest('merchant');
    }

    /** 確認コード欄への空・長大・記号混じりの入力はエラーになり、ログインされない */
    public function test_malformed_codes_are_refused(): void
    {
        $this->merchantUser();
        $this->login();
        foreach (['', str_repeat('9', 33), "' OR 1=1 --", '12345', '1234567', '１２３４５６'] as $code) {
            $this->post('/merchant/two-factor', ['code' => $code])->assertSessionHasErrors('code');
        }
        $this->assertGuest('merchant');
    }

    private function agentForm(TermsVersion $terms, array $over = []): array
    {
        return $over + ['agent_rank_id' => AgentRank::open()->orderBy('sort')->value('id'), 'business_type' => 'corp', 'company' => '株式会社モック販売',
            'representative' => '山田 太郎', 'email' => 'agent@example.com', 'phone' => '03-1234-5678', 'address' => '東京都千代田区1-1',
            'consent' => '1', 'consent_read' => '1', 'merchant_terms' => '1', 'merchant_terms_read' => '1', 'merchant_review' => '1', 'id_type' => 'license',
            'identity' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'), 'registration' => UploadedFile::fake()->create('touki.pdf', 100, 'application/pdf'),
            'usage' => 'online', 'store_name' => 'モック販売 本店', 'industry' => 'retail', 'terms_version' => $terms->id,
            'merchant_terms_version' => TermsVersion::current('merchant')->id];
    }

    /** 代理店申込は、代理店規約・加盟店規約を最後まで開いていない（既読の印がない）と同意できず、申込は保存されない */
    public function test_agent_application_requires_both_terms_to_be_read(): void
    {
        $agentTerms = TermsVersion::current('agent');
        $this->assertNotNull($agentTerms);
        foreach (['consent_read', 'merchant_terms_read', 'consent', 'merchant_terms'] as $field) {
            $this->post('/agent/apply', $this->agentForm($agentTerms, [$field => null]))->assertSessionHasErrors($field);
            $this->post('/agent/apply', $this->agentForm($agentTerms, [$field => '0']))->assertSessionHasErrors($field);
        }
        $this->assertSame(0, AgentApplication::count());
        $this->assertSame(0, MerchantApplication::count());
        $this->post('/agent/apply', $this->agentForm($agentTerms))->assertRedirect('/agent/apply/done');
        $this->assertSame(1, AgentApplication::count());
    }

    /** 申込画面を開いた後に規約が改訂された場合、古い版への同意では申し込めない */
    public function test_consent_to_an_outdated_terms_version_is_refused(): void
    {
        $old = TermsVersion::current('agent');
        $this->travel(1)->minutes();
        $new = TermsVersion::create(['kind' => 'agent', 'version' => '第2.0版', 'body' => '改訂', 'effective_at' => now()->subSecond()]);
        $this->assertSame($new->id, TermsVersion::current('agent')->id);
        $this->post('/agent/apply', $this->agentForm($old))->assertSessionHasErrors('terms_version');
        $this->assertSame(0, AgentApplication::count());
    }

    /** 加盟店ポータルからの代理店申込も、規約を最後まで開いていないと同意できない */
    public function test_merchant_portal_agent_application_requires_read_terms(): void
    {
        $owner = $this->merchantUser();
        $terms = TermsVersion::current('agent');
        $base = ['agent_rank_id' => AgentRank::open()->orderBy('sort')->value('id'), 'terms_version' => $terms->id, 'consent' => '1', 'consent_read' => '1', 'merchant_terms' => '1', 'merchant_terms_read' => '1'];
        $this->actingAs($owner, 'merchant')->post('/merchant/agent', ['consent_read' => null] + $base)->assertSessionHasErrors('consent_read');
        $this->assertSame(0, AgentApplication::count());
    }
}
