<?php

namespace Tests\Feature\Portal;

use App\Mail\AgentApplicationMail;
use App\Mail\AgentJoinFeeMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\AgentJoinFee;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\TermsVersion;
use App\Notifications\InvitationNotification;
use App\Services\Agents\Onboarding;
use App\Services\Agents\Rewards;
use App\Services\Agents\Settlements;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AgentApplicationTest extends TestCase
{
    use RefreshDatabase;

    private function form(array $over = []): array
    {
        return $over + ['agent_rank_id' => AgentRank::orderBy('sort')->skip(1)->value('id'), 'business_type' => 'corp', 'company' => '株式会社モック販売',
            'representative' => '山田 太郎', 'email' => 'Agent@Example.com', 'phone' => '03-1234-5678', 'address' => '東京都千代田区1-1', 'consent' => '1', 'merchant_review' => '1', 'id_type' => 'license',
            'identity' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'), 'registration' => UploadedFile::fake()->create('touki.pdf', 100, 'application/pdf')];
    }

    /** Steps 1 and 2 of the review, both passed. */
    private function passSteps(AdminUser $by, string $id = 'AR-1001'): void
    {
        $app = AgentApplication::where('public_id', $id)->firstOrFail();
        $this->actingAs($by, 'admin')->post("/admin/agent-reviews/{$id}/documents", ['doc' => collect($app->documents)->mapWithKeys(fn ($d) => [$d['kind'] => 'accepted'])->all()])
            ->assertSessionHas('status');
        $this->actingAs($by, 'admin')->post("/admin/agent-reviews/{$id}/screen", ['screening' => 'ok', 'industry_check' => 'ok'])->assertSessionHas('status');
    }

    public function test_apply_review_and_approve(): void
    {
        $this->seed(MasterSeeder::class);
        Storage::fake('local');
        Mail::fake();
        Notification::fake();
        $this->assertSame('第0.9版（案）', TermsVersion::current('agent')->version);   // draft seeded by the migration
        TermsVersion::where('kind', 'agent')->delete();
        $this->get('/agent/apply')->assertOk()->assertSee('準備中');
        TermsVersion::where('kind', 'agent')->delete();
        $terms = TermsVersion::create(['kind' => 'agent', 'version' => '第1.0版', 'body' => '本文', 'effective_at' => now()->subDay()]);
        $ref = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::orderBy('sort')->value('id'), 'business_type' => 'corp', 'company' => '紹介元',
            'representative' => 'x', 'email' => 'ref@example.com', 'phone' => '03-0000-0000']);
        $this->get('/agent/apply?ref=A-001')->assertOk()->assertSee('A-001')->assertSee('加盟金');

        $this->post('/agent/apply', $this->form(['terms_version' => $terms->id, 'identity' => null]))->assertSessionHasErrors('identity');
        $this->post('/agent/apply', $this->form(['terms_version' => $terms->id, 'id_type' => 'other']))->assertSessionHasErrors('id_type');
        $this->post('/agent/apply', $this->form(['terms_version' => $terms->id, 'merchant_review' => null]))->assertSessionHasErrors('merchant_review');
        $this->get('/agent/apply')->assertSee('履歴事項全部証明書（任意）')->assertSee('マイナンバーカード')->assertSee('加盟店審査をあわせて受けることに同意します');
        $this->post('/agent/apply', $this->form(['terms_version' => $terms->id, 'referrer_code' => 'A-999']))->assertSessionHasErrors('referrer_code');
        $this->post('/agent/apply', $this->form(['terms_version' => $terms->id, 'referrer_code' => 'a-001']))->assertRedirect('/agent/apply/done');
        $app = AgentApplication::firstOrFail();
        $this->assertSame(['AR-1001', 'documents', 'agent@example.com', $ref->id, 2], [$app->public_id, $app->status, $app->email, $app->referrer_agent_id, count($app->documents)]);
        $this->assertNotNull($app->merchant_review_agreed_at);
        Storage::disk('local')->assertExists($app->documents[0]['path']);
        Mail::assertSent(AgentApplicationMail::class, fn ($m) => $m->hasTo('agent@example.com') && $m->kind === 'received');

        $viewer = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->get('/admin/agent-reviews')->assertOk()->assertSee('AR-1001')->assertSee('株式会社モック販売');
        $this->actingAs($viewer, 'admin')->post('/admin/agent-reviews/AR-1001/approve', ['agent_rank_id' => $app->agent_rank_id])->assertForbidden();
        $reviewer = AdminUser::create(['name' => '佐藤', 'email' => 'r@example.com', 'password' => 'correct-horse-42', 'role' => 'reviewer']);
        $this->actingAs($reviewer, 'admin')->get('/admin/agent-reviews/AR-1001')->assertOk()->assertSee('ステップ1を確定')->assertSee('加盟店審査への同意');
        // no skipping: approval and screening wait for their step
        $this->actingAs($reviewer, 'admin')->post('/admin/agent-reviews/AR-1001/approve', ['agent_rank_id' => $app->agent_rank_id])->assertStatus(409);
        $this->actingAs($reviewer, 'admin')->post('/admin/agent-reviews/AR-1001/screen', ['screening' => 'ok', 'industry_check' => 'ok'])->assertStatus(409);
        $this->actingAs($reviewer, 'admin')->get('/admin/agent-reviews/AR-1001/documents/identity')->assertOk();
        $this->assertTrue(AuditLog::where('action', 'agent_application.document_viewed')->exists());

        // step 1: a returned document is re-submitted through the signed link, then accepted
        $this->actingAs($reviewer, 'admin')->post('/admin/agent-reviews/AR-1001/documents', ['doc' => ['identity' => 'accepted', 'registration' => 'returned']])
            ->assertSessionHasErrors('reason');
        $this->actingAs($reviewer, 'admin')->post('/admin/agent-reviews/AR-1001/documents', ['doc' => ['identity' => 'accepted', 'registration' => 'returned'], 'reason' => '文字が読めません']);
        $this->assertSame('incomplete', $app->fresh()->status);
        $url = null;
        Mail::assertSent(AgentApplicationMail::class, function ($m) use (&$url) {
            $url = $m->url;

            return $m->kind === 'documents' && str_contains($m->render(), '文字が読めません');
        });
        auth('admin')->logout();
        $this->get('/agent/apply/AR-1001/documents')->assertForbidden();   // unsigned
        $this->get($url)->assertOk()->assertSee('履歴事項全部証明書')->assertDontSee('本人確認書類（代表者）');
        $old = collect($app->fresh()->documents)->firstWhere('kind', 'registration')['path'];
        $this->post(\URL::temporarySignedRoute('agent.apply.resubmit', now()->addHour(), ['application' => $app]),
            ['doc_registration' => UploadedFile::fake()->create('new.pdf', 100, 'application/pdf')])->assertRedirect('/agent/apply/done');
        Storage::disk('local')->assertMissing($old);
        $this->assertSame('documents', $app->fresh()->status);
        $this->assertSame(['accepted', 'pending'], collect($app->fresh()->documents)->pluck('status')->all());
        $this->get($url)->assertStatus(410);
        $this->passSteps($reviewer);
        $this->assertSame('contract', $app->fresh()->status);
        $this->actingAs($reviewer, 'admin')->get('/admin/agent-reviews/AR-1001')->assertOk()->assertSee('代理店コードを発行する');

        $rank = AgentRank::orderBy('sort')->value('id');   // decided lower than applied
        $this->actingAs($reviewer, 'admin')->post('/admin/agent-reviews/AR-1001/approve', ['agent_rank_id' => $rank])->assertRedirect();
        $agent = Agent::where('email', 'agent@example.com')->firstOrFail();
        $this->assertSame(['A-002', $rank, $ref->id, 'active'], [$agent->code, $agent->agent_rank_id, $agent->referrer_agent_id, $agent->status]);
        $this->assertSame(['approved', $agent->id], [$app->fresh()->status, $app->fresh()->agent_id]);
        Notification::assertSentTo($agent->users()->firstOrFail(), InvitationNotification::class);
        $this->actingAs($reviewer, 'admin')->post('/admin/agent-reviews/AR-1001/approve', ['agent_rank_id' => $rank])->assertStatus(409);
        $this->actingAs($reviewer, 'admin')->post('/admin/agent-reviews/AR-1001/reject', ['reason' => 'x'])->assertStatus(409);
    }

    public function test_rejection_mails_the_applicant(): void
    {
        $this->seed(MasterSeeder::class);
        Storage::fake('local');
        Mail::fake();
        TermsVersion::where('kind', 'agent')->delete();
        $terms = TermsVersion::create(['kind' => 'agent', 'version' => '第1.0版', 'body' => '本文', 'effective_at' => now()->subDay()]);
        $this->post('/agent/apply', $this->form(['terms_version' => $terms->id, 'business_type' => 'sole', 'registration' => null]))->assertRedirect('/agent/apply/done');
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->actingAs($admin, 'admin')->post('/admin/agent-reviews/AR-1001/reject')->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'admin')->post('/admin/agent-reviews/AR-1001/reject', ['reason' => '反社チェック'])->assertSessionHas('status');
        $this->assertSame('rejected', AgentApplication::firstOrFail()->status);
        Mail::assertSent(AgentApplicationMail::class, fn ($m) => $m->kind === 'rejected' && ! str_contains($m->render(), '反社チェック'));
    }

    public function test_join_fee_invoice_and_referral_reward(): void
    {
        $this->seed(MasterSeeder::class);
        Storage::fake('local');
        Mail::fake();
        Notification::fake();
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => ['company' => '株式会社ガネッチ', 'postal' => '100-0001', 'address' => '東京都千代田区1-1',
            'registration_number' => 'T1234567890123', 'bank' => 'みなと銀行 本店 普通 7654321']]);
        TermsVersion::where('kind', 'agent')->delete();
        $terms = TermsVersion::create(['kind' => 'agent', 'version' => '第1.0版', 'body' => '本文', 'effective_at' => now()->subDay()]);
        $ref = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::where('code', 'L1')->value('id'), 'business_type' => 'corp', 'company' => '紹介元',
            'representative' => 'x', 'email' => 'ref@example.com', 'phone' => '03-0000-0000']);
        $this->post('/agent/apply', $this->form(['terms_version' => $terms->id, 'referrer_code' => 'A-001']))->assertRedirect('/agent/apply/done');
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->passSteps($admin);
        $this->actingAs($admin, 'admin')->post('/admin/agent-reviews/AR-1001/approve', ['agent_rank_id' => AgentRank::where('code', 'L2')->value('id')])->assertRedirect();

        // L2: ¥398,000 (tax-inclusive), invoiced on approval
        $fee = AgentJoinFee::firstOrFail();
        $this->assertSame(['JF-0001', 398000, 36181, 'unpaid', $ref->id], [$fee->number, $fee->amount_jpy, $fee->tax_jpy, $fee->status, $fee->referrer_agent_id]);
        Mail::assertSent(AgentJoinFeeMail::class, fn ($m) => $m->hasTo('agent@example.com'));
        $this->actingAs($admin, 'admin')->get('/admin/join-fees/JF-0001')->assertOk()->assertSee('¥398,000')->assertSee('入金確認後に紹介報酬を計上');
        $this->actingAs($admin, 'admin')->post('/admin/join-fees/issue/'.$fee->agent_id)->assertSessionHas('error');   // already issued

        // the new agent waits for the payment: no login, no invitation; the invoice is reached by the signed link in the mail
        $this->assertSame('awaiting_fee', $fee->agent->status);
        Notification::assertNothingSent();
        $newUser = AgentUser::where('agent_id', $fee->agent_id)->firstOrFail();
        $this->actingAs($newUser, 'agent')->get('/agent/join-fees/JF-0001')->assertRedirect('/agent/login');
        $link = null;
        Mail::assertSent(AgentJoinFeeMail::class, function ($m) use (&$link) {
            preg_match('#href="([^"]*join-fee-invoice[^"]*)"#', $m->render(), $x);
            $link = html_entity_decode($x[1] ?? '');

            return $link !== '';
        });
        $this->get($link)->assertOk()->assertSee('JF0001')->assertSee('パスワード設定のご案内');
        $this->get('/agent/join-fee-invoice/JF-0001')->assertForbidden();
        $this->assertSame(0, app(Settlements::class)->pending(now()->format('Y-m'))->where('agent.id', $fee->agent_id)->count());
        $refUser = AgentUser::create(['agent_id' => $ref->id, 'name' => 'r', 'email' => 'ref@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($refUser, 'agent')->get('/agent/join-fees/JF-0001')->assertNotFound();
        $this->actingAs($refUser, 'agent')->get('/agent/referrals')->assertOk()->assertSee('株式会社モック販売')->assertSee('加盟金入金待ち');

        // paid: L1 refers at 5% → ¥19,900 in that month's rewards
        $this->actingAs($admin, 'admin')->post('/admin/join-fees/JF-0001/paid', ['paid_on' => today()->toDateString()])->assertSessionHas('status');
        $this->assertSame([19900, '0.050000'], [$fee->fresh()->referral_amount, (string) $fee->fresh()->referral_rate]);
        // the payment starts the agent and sends the owner's invitation
        $this->assertSame('active', $fee->agent->fresh()->status);
        Notification::assertSentTo($newUser, InvitationNotification::class);
        $this->actingAs($newUser->fresh(), 'agent')->get('/agent/join-fees/JF-0001')->assertOk()->assertSee('JF0001');
        $r = app(Rewards::class)->forMonth($ref->fresh(), now()->format('Y-m'));
        $this->assertSame(19900, $r['referral']['amount']);
        $this->assertSame(19900 - $r['monthly_fee'] + $r['terminal']['amount'] + $r['continuing']['amount'], $r['net']);
        $this->actingAs($refUser, 'agent')->get('/agent/referrals')->assertSee('¥19,900')->assertSee('加盟金入金済');
        $this->actingAs($refUser, 'agent')->get('/agent/rewards')->assertSee('株式会社モック販売');
        $this->actingAs($admin, 'admin')->post('/admin/join-fees/JF-0001/paid', ['paid_on' => today()->toDateString()])->assertStatus(409);
    }

    public function test_operator_can_start_an_agent_before_the_join_fee(): void
    {
        $this->seed(MasterSeeder::class);
        Mail::fake();
        Notification::fake();
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        [$agent, $owner, $sent] = app(Onboarding::class)->create(['agent_rank_id' => AgentRank::where('code', 'L2')->value('id'),
            'business_type' => 'corp', 'company' => '株式会社先行', 'representative' => 'x', 'email' => 'early@example.com', 'phone' => '03-0000-0000'], 'x', $admin);
        $this->assertSame(['awaiting_fee', false], [$agent->status, $sent]);
        $this->actingAs($admin, 'admin')->get('/admin/agents/'.$agent->id)->assertOk()->assertSee('加盟金の入金待ちです')->assertSee('入金前に利用開始');
        $this->actingAs($admin, 'admin')->post('/admin/agents/'.$agent->id.'/users/'.$owner->id.'/invitation')->assertStatus(409);
        $this->actingAs($admin, 'admin')->post('/admin/agents/'.$agent->id.'/resume', ['reason' => '契約上の特例'])->assertSessionHas('status');
        $this->assertSame('active', $agent->fresh()->status);
        Notification::assertSentTo($owner, InvitationNotification::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'agent.activated', 'reason' => '契約上の特例']);
    }
}
