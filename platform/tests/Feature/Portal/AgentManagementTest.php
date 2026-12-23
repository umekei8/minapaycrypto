<?php

namespace Tests\Feature\Portal;

use App\Mail\AgentEnabledMail;
use App\Mail\AgentStatusMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\TermsVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class AgentManagementTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        TermsVersion::create(['kind' => 'agent', 'version' => '第1.0版', 'body' => "第1条\n本文", 'effective_at' => now()->subDay()]);
    }

    /** Approves the latest agent application (rank as applied) and returns the agent it issued. */
    private function approveLatest(): Agent
    {
        $app = AgentApplication::latest('id')->firstOrFail();
        $super = AdminUser::firstOrCreate(['email' => 'super@example.com'], ['name' => 's', 'password' => 'correct-horse-42', 'role' => 'super']);
        // the linked merchant review first; its approval moves the agent application to step 3
        $r = $app->merchantApplication;
        $this->actingAs($super, 'admin')->post("/admin/reviews/{$r->public_id}/documents", ['doc' => $r->documents->mapWithKeys(fn ($d) => [$d->id => 'accepted'])->all()]);
        $this->actingAs($super, 'admin')->post("/admin/reviews/{$r->public_id}/screen", ['screening' => 'ok', 'industry_check' => 'ok']);
        $this->actingAs($super, 'admin')->post("/admin/reviews/{$r->public_id}/approve")->assertRedirect();
        $this->actingAs($super, 'admin')->post("/admin/agent-reviews/{$app->public_id}/approve", ['agent_rank_id' => $app->agent_rank_id])->assertRedirect();

        return Agent::latest('id')->firstOrFail();
    }

    private function admin(string $role = 'admin'): AdminUser
    {
        return AdminUser::create(['name' => $role, 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    private function form(array $over = []): array
    {
        return $over + [
            'agent_rank_id' => AgentRank::orderBy('sort')->value('id'), 'business_type' => 'corp', 'company' => '株式会社リンク',
            'representative' => '佐藤 一郎', 'email' => 'Agent@Example.com', 'phone' => '03-2222-3333', 'postal_code' => '1500001',
            'address' => '東京都渋谷区1-1', 'consent' => '1', 'consent_read' => '1', 'merchant_terms' => '1', 'merchant_terms_read' => '1', 'merchant_review' => '1', 'id_type' => 'mynumber',
            'identity' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'),
            'usage' => 'online', 'store_name' => '本店', 'industry' => 'service',
        ];
    }

    private function agent(string $code, string $email): Agent
    {
        return Agent::create(['code' => $code, 'agent_rank_id' => AgentRank::orderBy('sort')->value('id'), 'business_type' => 'corp',
            'company' => "代理店{$code}", 'representative' => 'x', 'email' => $email, 'phone' => '03-0000-0000']);
    }

    public function test_proxy_registration_creates_the_agent_and_its_owner_and_sends_the_start_mail(): void
    {
        Notification::fake();
        AgentRank::where('code', 'L1')->update(['accepts_applications' => true]);   // this flow uses the free rank (closed by default)
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->post('/admin/agents', $this->form(['consent' => null]))->assertSessionHasErrors('consent');
        $this->actingAs($admin, 'admin')->post('/admin/agents', $this->form(['merchant_review' => null]))->assertSessionHasErrors('merchant_review');
        $this->actingAs($admin, 'admin')->post('/admin/agents', $this->form(['identity' => null]))->assertSessionHasErrors('identity');
        $this->actingAs($admin, 'admin')->post('/admin/agents', $this->form(['referrer_code' => 'A-999']))->assertSessionHasErrors('referrer_code');

        $this->actingAs($admin, 'admin')->post('/admin/agents', $this->form(['invoice_registration_number' => 'T1234567890123']))->assertRedirect('/admin/agent-reviews/AR-1001');
        $this->assertSame(0, Agent::count());   // nothing is issued before the review
        $app = AgentApplication::firstOrFail();
        $this->assertSame(['proxy', 'merchant_review', []], [$app->source, $app->status, $app->documents]);
        $r = $app->merchantApplication;
        $this->assertSame(['agent', $admin->id, '本店', [['identity', 'mynumber']]], [$r->source, $r->created_by, $r->store_name, $r->documents->map(fn ($d) => [$d->kind, $d->id_type])->all()]);
        $this->assertNotNull($app->merchant_review_agreed_at);
        $this->actingAs($admin, 'admin')->get('/admin/agent-reviews/AR-1001')->assertOk()->assertSee('管理画面で代理入力')->assertSee($r->public_id);
        $this->actingAs($admin, 'admin')->get('/admin/reviews/'.$r->public_id)->assertOk()->assertSee('管理画面で代理入力：admin')->assertSee('本人確認書類（代表者）：マイナンバーカード');
        $this->actingAs($admin, 'admin')->post('/admin/agents', $this->form())->assertSessionHasErrors('email');   // already under review
        $a = $this->approveLatest();
        $this->assertSame('T1234567890123', $a->invoice_registration_number);
        $this->assertSame(['A-001', 'agent@example.com', '150-0001', 'active'], [$a->code, $a->email, $a->postal_code, $a->status]);
        $owner = AgentUser::firstOrFail();
        $this->assertSame(['agent@example.com', 'owner', $a->id], [$owner->email, $owner->role, $owner->agent_id]);
        // an agent that is also a merchant logs in through the merchant portal: the start mail, no password invitation
        Mail::assertSent(AgentEnabledMail::class, fn ($m) => $m->hasTo('agent@example.com'));
        Notification::assertNothingSentTo($owner);
        $this->assertSame($a->merchant_id, Merchant::where('email', 'agent@example.com')->value('id'));
        $this->assertTrue(AuditLog::where('action', 'agent.created')->first()->after['terms_consent']['proxy']);

        // the login e-mail must be unique; the referrer code is case-insensitive
        $this->actingAs($admin, 'admin')->post('/admin/agents', $this->form(['email' => 'agent@example.com']))->assertSessionHasErrors('email');
        $this->actingAs($admin, 'admin')->post('/admin/agents', $this->form(['email' => 'second@example.com', 'company' => '二次代理店', 'referrer_code' => 'a-001']));
        $second = $this->approveLatest();
        $this->assertSame(['A-002', $a->id], [$second->code, $second->referrer_agent_id]);

        // an agent cannot refer itself
        $this->actingAs($admin, 'admin')->put("/admin/agents/{$second->id}", $this->form(['email' => 'second@example.com', 'referrer_code' => 'A-002']))
            ->assertSessionHasErrors('referrer_code');

        $this->actingAs($admin, 'admin')->get('/admin/agents')->assertOk()->assertSee('A-001')->assertSee('二次代理店');
        $this->actingAs($admin, 'admin')->get("/admin/agents/{$a->id}")->assertOk()->assertSee('agent@example.com')->assertSee('二次代理店');
        $this->actingAs($admin, 'admin')->get('/admin/agents/create')->assertOk();
        $this->actingAs($admin, 'admin')->get("/admin/agents/{$a->id}/edit")->assertOk();
    }

    public function test_only_super_and_admin_roles_can_change_agents(): void
    {
        $a = $this->agent('A-001', 'a@example.com');
        foreach (['support', 'accounting'] as $role) {
            $u = $this->admin($role);
            $this->actingAs($u, 'admin')->get('/admin/agents')->assertOk();
            $this->actingAs($u, 'admin')->get("/admin/agents/{$a->id}")->assertOk();
            $this->actingAs($u, 'admin')->get('/admin/agents/create')->assertForbidden();
            $this->actingAs($u, 'admin')->post("/admin/agents/{$a->id}/suspend", ['reason' => 'x'])->assertForbidden();
        }
        $this->assertSame('active', $a->fresh()->status);
    }

    public function test_suspension_logs_the_agent_out_and_notifies_by_mail(): void
    {
        Mail::fake();
        $a = $this->agent('A-001', 'a@example.com');
        $user = AgentUser::create(['agent_id' => $a->id, 'name' => '佐藤', 'email' => 'a@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($user, 'agent')->get('/agent')->assertOk();

        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->post("/admin/agents/{$a->id}/suspend")->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'admin')->post("/admin/agents/{$a->id}/suspend", ['reason' => '契約違反'])->assertSessionHas('status');
        $this->assertSame(['suspended', '契約違反'], [$a->fresh()->status, $a->fresh()->suspend_reason]);
        Mail::assertSent(AgentStatusMail::class, fn ($m) => $m->hasTo('a@example.com'));
        $this->assertSame('契約違反', AuditLog::where('action', 'agent.suspended')->first()->reason);

        $this->actingAs($user, 'agent')->get('/agent')->assertRedirect('/agent/login');

        $this->actingAs($admin, 'admin')->post("/admin/agents/{$a->id}/resume", ['reason' => '解消'])->assertSessionHas('status');
        $this->assertSame(['active', null], [$a->fresh()->status, $a->fresh()->suspend_reason]);
        Mail::assertSent(AgentStatusMail::class, 2);
    }

    public function test_agent_pages_show_only_the_agents_own_merchants_and_totals(): void
    {
        $mine = $this->agent('A-001', 'a@example.com');
        $other = $this->agent('A-002', 'b@example.com');
        $this->merchant->update(['agent_id' => $mine->id]);
        Merchant::create(['code' => 'M-0002', 'agent_id' => $other->id, 'business_type' => 'corp', 'company' => '他社', 'store_name' => '他社の店',
            'industry' => 'retail', 'usage' => 'terminal', 'representative' => 'x', 'email' => 'o@example.com', 'phone' => '03-0000-0000', 'enabled_currencies' => ['BTC']]);
        $p = $this->pay(['amount_jpy' => 1200, 'currency' => 'BTC']);
        $p->forceFill(['status' => 'confirmed', 'received_amount' => '0.0001', 'confirmed_at' => now()->subHour()])->save();
        $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);    // not completed: not counted

        $user = AgentUser::create(['agent_id' => $mine->id, 'name' => '佐藤', 'email' => 'a@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($user, 'agent')->get('/agent')->assertOk()->assertSee('A-001');
        $this->actingAs($user, 'agent')->get('/agent/merchants')->assertOk()->assertSee('テスト店')->assertDontSee('他社の店')
            ->assertSee('¥'.number_format($p->fresh()->total_jpy), false);
        $this->actingAs($user, 'agent')->get('/agent/urls')->assertOk()->assertSee('ref=A-001', false)->assertDontSee('ref=A-002', false);
        $this->actingAs($user, 'agent')->get('/agent/profile')->assertOk()->assertSee('代理店A-001')->assertDontSee('代理店A-002');
    }
}
