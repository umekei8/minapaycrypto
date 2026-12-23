<?php

namespace Tests\Feature\Portal;

use App\Mail\AgentApplicationMail;
use App\Mail\AgentEnabledMail;
use App\Mail\AgentJoinFeeMail;
use App\Mail\ApplicationMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\AgentJoinFee;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\Merchant;
use App\Models\MerchantUser;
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
        return $over + ['agent_rank_id' => AgentRank::open()->orderBy('sort')->skip(1)->value('id'), 'business_type' => 'corp', 'company' => '株式会社モック販売',
            'representative' => '山田 太郎', 'email' => 'Agent@Example.com', 'phone' => '03-1234-5678', 'address' => '東京都千代田区1-1', 'consent' => '1', 'consent_read' => '1', 'merchant_terms' => '1', 'merchant_terms_read' => '1', 'merchant_review' => '1', 'id_type' => 'license',
            'identity' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'), 'registration' => UploadedFile::fake()->create('touki.pdf', 100, 'application/pdf'),
            'usage' => 'online', 'store_name' => 'モック販売 本店', 'industry' => 'retail', 'merchant_terms_version' => TermsVersion::current('merchant')->id];
    }

    /** The merchant review linked to the agent application, passed and approved: the agent application moves to step 3. */
    private function passSteps(AdminUser $by, string $id = 'AR-1001'): void
    {
        $r = AgentApplication::where('public_id', $id)->firstOrFail()->merchantApplication;
        $this->actingAs($by, 'admin')->post("/admin/reviews/{$r->public_id}/documents", ['doc' => $r->documents->mapWithKeys(fn ($d) => [$d->id => 'accepted'])->all()])->assertSessionHas('status');
        $this->actingAs($by, 'admin')->post("/admin/reviews/{$r->public_id}/screen", ['screening' => 'ok', 'industry_check' => 'ok'])->assertSessionHas('status');
        $this->actingAs($by, 'admin')->post("/admin/reviews/{$r->public_id}/approve")->assertRedirect();
    }

    public function test_apply_review_and_approve(): void
    {
        $this->seed(MasterSeeder::class);
        AgentRank::where('code', 'L1')->update(['accepts_applications' => true]);   // these flows use the free rank (closed by default)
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
        $this->get('/agent/apply')->assertSee('履歴事項全部証明書（任意）')->assertSee('マイナンバーカード')->assertSee('加盟店審査をあわせて受けること')->assertSee('加盟店としての情報');
        $this->post('/agent/apply', $this->form(['terms_version' => $terms->id, 'referrer_code' => 'A-999']))->assertSessionHasErrors('referrer_code');
        $this->post('/agent/apply', $this->form(['terms_version' => $terms->id, 'referrer_code' => 'a-001']))->assertRedirect('/agent/apply/done');
        $app = AgentApplication::firstOrFail();
        $this->assertSame(['AR-1001', 'merchant_review', 'agent@example.com', $ref->id, []], [$app->public_id, $app->status, $app->email, $app->referrer_agent_id, $app->documents]);
        $this->assertNotNull($app->merchant_review_agreed_at);
        // the merchant review is created with the documents
        $r = $app->merchantApplication;
        $this->assertSame(['agent', 'documents', 'モック販売 本店', 'agent@example.com', $ref->id, 2], [$r->source, $r->status, $r->store_name, $r->email, $r->agent_id, $r->documents->count()]);
        $this->assertSame(TermsVersion::current('merchant')->id, $r->terms_version_id);
        Storage::disk('local')->assertExists($r->documents->first()->path);
        Mail::assertSent(AgentApplicationMail::class, fn ($m) => $m->hasTo('agent@example.com') && $m->kind === 'received' && str_contains($m->render(), '加盟店管理画面'));
        Mail::assertNotSent(ApplicationMail::class);

        $viewer = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->get('/admin/agent-reviews')->assertOk()->assertSee('AR-1001')->assertSee('株式会社モック販売');
        $this->actingAs($viewer, 'admin')->post('/admin/agent-reviews/AR-1001/approve', ['agent_rank_id' => $app->agent_rank_id])->assertForbidden();
        $reviewer = AdminUser::create(['name' => '佐藤', 'email' => 'r@example.com', 'password' => 'correct-horse-42', 'role' => 'reviewer']);
        $this->actingAs($reviewer, 'admin')->get('/admin/agent-reviews/AR-1001')->assertOk()->assertSee('加盟店審査中')->assertSee($r->public_id)->assertSee('書類は加盟店審査で確認します')
            ->assertDontSee('ステップ1を確定');
        $this->actingAs($reviewer, 'admin')->get('/admin/reviews/'.$r->public_id)->assertOk()->assertSee('代理店のお申込み')->assertSee('AR-1001');
        // no skipping: the agent steps wait for the merchant review
        $this->actingAs($reviewer, 'admin')->post('/admin/agent-reviews/AR-1001/approve', ['agent_rank_id' => $app->agent_rank_id])->assertStatus(409);
        $this->actingAs($reviewer, 'admin')->post('/admin/agent-reviews/AR-1001/screen', ['screening' => 'ok', 'industry_check' => 'ok'])->assertStatus(409);
        $this->actingAs($reviewer, 'admin')->post('/admin/agent-reviews/AR-1001/documents', ['doc' => ['identity' => 'accepted']])->assertStatus(409);

        $this->passSteps($reviewer);
        $merchant = Merchant::where('email', 'agent@example.com')->firstOrFail();
        $this->assertSame($merchant->id, $app->fresh()->merchant_id);
        Notification::assertSentTo(MerchantUser::where('merchant_id', $merchant->id)->firstOrFail(), InvitationNotification::class);
        $this->assertSame('contract', $app->fresh()->status);
        $this->actingAs($reviewer, 'admin')->get('/admin/agent-reviews/AR-1001')->assertOk()->assertSee('代理店コードを発行する');

        $rank = AgentRank::open()->orderBy('sort')->value('id');   // decided lower than applied
        $this->actingAs($reviewer, 'admin')->post('/admin/agent-reviews/AR-1001/approve', ['agent_rank_id' => $rank])->assertRedirect();
        $agent = Agent::where('email', 'agent@example.com')->firstOrFail();
        $this->assertSame(['A-002', $rank, $ref->id, 'active', $merchant->id], [$agent->code, $agent->agent_rank_id, $agent->referrer_agent_id, $agent->status, $agent->merchant_id]);
        $this->assertSame(['approved', $agent->id], [$app->fresh()->status, $app->fresh()->agent_id]);
        // the agent features are reached from the merchant portal: no agent password invitation
        Mail::assertSent(AgentEnabledMail::class, fn ($m) => $m->hasTo('agent@example.com') && str_contains($m->render(), 'A-002'));
        Notification::assertNotSentTo($agent->users()->firstOrFail(), InvitationNotification::class);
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

        // rejecting the merchant review rejects the agent application waiting on it
        $this->post('/agent/apply', $this->form(['terms_version' => $terms->id, 'email' => 'second@example.com']))->assertRedirect('/agent/apply/done');
        $second = AgentApplication::where('email', 'second@example.com')->firstOrFail();
        $this->actingAs($admin, 'admin')->post('/admin/reviews/'.$second->merchantApplication->public_id.'/reject', ['reason' => '業種'])->assertSessionHas('status');
        $this->assertSame(['rejected', 'rejected'], [$second->fresh()->status, $second->merchantApplication->fresh()->status]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'agent_application.rejected', 'subject_id' => $second->id, 'reason' => '加盟店審査で却下']);
    }

    public function test_existing_merchant_applies_from_the_merchant_portal_and_opens_the_agent_screens(): void
    {
        $this->seed(MasterSeeder::class);
        AgentRank::where('code', 'L1')->update(['accepts_applications' => true]);   // these flows use the free rank (closed by default)
        Mail::fake();
        Notification::fake();
        $merchant = Merchant::create(['code' => 'M-0001', 'business_type' => 'corp', 'company' => '株式会社喫茶', 'store_name' => '喫茶みなと', 'industry' => 'food',
            'usage' => 'online', 'enabled_currencies' => ['BTC'], 'representative' => '港 花子', 'email' => 'cafe@example.com', 'phone' => '03-1111-2222', 'address' => '東京都港区1-1']);
        $owner = MerchantUser::create(['merchant_id' => $merchant->id, 'name' => '港 花子', 'email' => 'cafe@example.com', 'password' => 'correct-horse-42']);
        $staff = MerchantUser::create(['merchant_id' => $merchant->id, 'name' => 's', 'email' => 'staff@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $terms = TermsVersion::current('agent');

        // the public form sends registered merchants to the merchant portal
        $this->post('/agent/apply', $this->form(['terms_version' => $terms->id, 'email' => 'cafe@example.com']))->assertSessionHasErrors('email');
        $this->get('/agent/apply')->assertSee('すでに加盟店の方は');

        $this->actingAs($staff, 'merchant')->get('/merchant/agent')->assertForbidden();
        $this->actingAs($owner, 'merchant')->get('/merchant')->assertOk()->assertSee('代理店に申し込む');
        $this->actingAs($owner, 'merchant')->get('/merchant/agent')->assertOk()->assertSee('再提出は不要')->assertSee($terms->version);
        $this->actingAs($owner, 'merchant')->post('/merchant/agent', ['agent_rank_id' => AgentRank::open()->orderBy('sort')->value('id'), 'terms_version' => $terms->id])
            ->assertSessionHasErrors('consent');
        $this->actingAs($owner, 'merchant')->post('/merchant/agent', ['agent_rank_id' => AgentRank::open()->orderBy('sort')->value('id'), 'terms_version' => $terms->id, 'consent' => '1', 'consent_read' => '1', 'merchant_terms' => '1', 'merchant_terms_read' => '1'])
            ->assertRedirect('/merchant/agent');
        $app = AgentApplication::firstOrFail();
        $this->assertSame(['merchant', 'review', $merchant->id, '株式会社喫茶', 'cafe@example.com', []], [$app->source, $app->status, $app->merchant_id, $app->company, $app->email, $app->documents]);
        Mail::assertSent(AgentApplicationMail::class, fn ($m) => $m->kind === 'received' && str_contains($m->render(), 'ご登録済みの加盟店情報'));
        $this->actingAs($owner, 'merchant')->get('/merchant/agent')->assertSee('代理店のお申込み（AR-1001）')->assertSee('審査中');
        $this->actingAs($owner, 'merchant')->post('/merchant/agent', ['agent_rank_id' => AgentRank::open()->orderBy('sort')->value('id'), 'terms_version' => $terms->id, 'consent' => '1', 'consent_read' => '1', 'merchant_terms' => '1', 'merchant_terms_read' => '1'])
            ->assertStatus(409);

        // step 2 and 3 in the agent review
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->actingAs($admin, 'admin')->get('/admin/agent-reviews/AR-1001')->assertOk()->assertSee('加盟店管理画面から（既存の加盟店）')->assertSee('M-0001');
        $this->actingAs($admin, 'admin')->post('/admin/agent-reviews/AR-1001/screen', ['screening' => 'ok', 'industry_check' => 'ok'])->assertSessionHas('status');
        $this->actingAs($admin, 'admin')->post('/admin/agent-reviews/AR-1001/approve', ['agent_rank_id' => AgentRank::orderBy('sort')->value('id')])->assertRedirect();
        $agent = Agent::where('merchant_id', $merchant->id)->firstOrFail();
        $this->assertSame('active', $agent->status);
        Mail::assertSent(AgentEnabledMail::class);

        // the menu opens the agent screens through a one-time hand-over
        $this->actingAs($owner, 'merchant')->get('/merchant')->assertOk()->assertSee('紹介URL')->assertDontSee('代理店に申し込む');
        $this->actingAs($owner, 'merchant')->get('/merchant/agent/open?to=admin.dashboard')->assertNotFound();
        $res = $this->actingAs($owner, 'merchant')->get('/merchant/agent/open?to=agent.urls');
        $this->assertMatchesRegularExpression('#/agent/sso/[A-Za-z0-9]{48}$#', $sso = $res->headers->get('Location'));
        $this->get($sso)->assertRedirect('/agent/urls');
        $this->assertSame($agent->id, auth('agent')->user()->agent_id);
        $this->assertDatabaseHas('login_histories', ['user_type' => 'agent', 'method' => 'merchant_sso', 'result' => 'success']);
        // and back to the merchant portal from the agent menu
        $this->get('/agent/urls')->assertSee('加盟店管理画面へ');
        $back = $this->get('/agent/to-merchant')->headers->get('Location');
        $this->assertMatchesRegularExpression('#/merchant/from-agent/[A-Za-z0-9]{48}$#', $back);
        auth('merchant')->logout();
        $this->get($back)->assertRedirect('/merchant');
        $this->assertSame($owner->id, auth('merchant')->id());
        $this->get($back)->assertRedirect('/merchant/login');   // one-time
        auth('agent')->logout();
        $this->get($sso)->assertRedirect('/agent/login');   // one-time
        $this->assertNull(auth('agent')->user());

        // a suspended agent cannot be opened
        $agent->update(['status' => 'suspended']);
        $this->actingAs($owner, 'merchant')->get('/merchant/agent/open?to=agent.urls')->assertRedirect('/merchant/agent');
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
        $newUser = AgentUser::where('agent_id', $fee->agent_id)->firstOrFail();
        Notification::assertNotSentTo($newUser, InvitationNotification::class);
        Mail::assertNotSent(AgentEnabledMail::class);
        $this->actingAs($newUser, 'agent')->get('/agent/join-fees/JF-0001')->assertRedirect('/agent/login');
        $link = null;
        Mail::assertSent(AgentJoinFeeMail::class, function ($m) use (&$link) {
            preg_match('#href="([^"]*join-fee-invoice[^"]*)"#', $m->render(), $x);
            $link = html_entity_decode($x[1] ?? '');

            return $link !== '';
        });
        $this->get($link)->assertOk()->assertSee('JF0001')->assertSee('加盟店管理画面から代理店の機能');
        $this->get('/agent/join-fee-invoice/JF-0001')->assertForbidden();
        $this->assertSame(0, app(Settlements::class)->pending(now()->format('Y-m'))->where('agent.id', $fee->agent_id)->count());
        $refUser = AgentUser::create(['agent_id' => $ref->id, 'name' => 'r', 'email' => 'ref@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($refUser, 'agent')->get('/agent/join-fees/JF-0001')->assertNotFound();
        $this->actingAs($refUser, 'agent')->get('/agent/referrals')->assertOk()->assertSee('株式会社モック販売')->assertSee('加盟金入金待ち');

        // paid: L1 refers at 5% → ¥19,900 in that month's rewards
        $this->actingAs($admin, 'admin')->post('/admin/join-fees/JF-0001/paid', ['paid_on' => today()->toDateString()])->assertSessionHas('status');
        $this->assertSame([19900, '0.050000'], [$fee->fresh()->referral_amount, (string) $fee->fresh()->referral_rate]);
        // the payment starts the agent; as a merchant too, it is told to use the merchant portal
        $this->assertSame('active', $fee->agent->fresh()->status);
        Mail::assertSent(AgentEnabledMail::class, fn ($m) => $m->hasTo('agent@example.com'));
        $this->actingAs($newUser->fresh(), 'agent')->get('/agent/join-fees/JF-0001')->assertOk()->assertSee('JF0001');
        $r = app(Rewards::class)->forMonth($ref->fresh(), now()->format('Y-m'));
        $this->assertSame(19900, $r['referral']['amount']);
        $this->assertSame(19900 - $r['monthly_fee'] + $r['terminal']['amount'] + $r['continuing']['amount'], $r['net']);
        $this->actingAs($refUser, 'agent')->get('/agent/referrals')->assertSee('¥19,900')->assertSee('加盟金入金済');
        $this->actingAs($refUser, 'agent')->get('/agent/rewards')->assertSee('株式会社モック販売');
        // a suspended referral shows as suspended, not by its fee
        $fee->agent->update(['status' => 'suspended']);
        $this->actingAs($refUser, 'agent')->get('/agent/referrals')->assertSee('停止中')->assertDontSee('加盟金入金済');
        $this->actingAs($admin, 'admin')->post('/admin/join-fees/JF-0001/paid', ['paid_on' => today()->toDateString()])->assertRedirect()->assertSessionHas('error', '状態が変わったため操作できませんでした。画面を更新してください。');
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

    /** L1 is for existing agents only: it is not offered nor accepted for new agents; an L1 agent keeps L1. */
    public function test_l1_takes_no_new_applications(): void
    {
        $this->seed(MasterSeeder::class);
        Storage::fake('local');
        Mail::fake();
        $terms = TermsVersion::create(['kind' => 'agent', 'version' => '第1.0版', 'body' => '本文', 'effective_at' => now()->subDay()]);
        $l1 = AgentRank::where('code', 'L1')->firstOrFail();
        $l2 = AgentRank::where('code', 'L2')->firstOrFail();
        $this->assertFalse($l1->accepts_applications);

        $page = $this->get('/agent/apply')->assertOk()->getContent();
        $this->assertStringNotContainsString('L1 ベーシック（', $page);
        $this->assertStringContainsString('L2 スタンダード（', $page);
        $this->post('/agent/apply', $this->form(['terms_version' => $terms->id, 'agent_rank_id' => $l1->id]))->assertSessionHasErrors('agent_rank_id');
        $this->assertSame(0, AgentApplication::count());
        $this->post('/agent/apply', $this->form(['terms_version' => $terms->id, 'agent_rank_id' => $l2->id]))->assertRedirect('/agent/apply/done');

        $admin0 = AdminUser::create(['name' => '閲覧', 'email' => 'view@example.com', 'password' => 'x', 'role' => 'viewer']);
        $this->actingAs($admin0, 'admin')->get('/admin/agent-reviews')->assertOk()->assertSeeInOrder(['新規の申込：今日', '1', '件 ／ 今月', '1']);
        $this->actingAs($admin0, 'admin')->get('/admin/agents')->assertOk()->assertSee('今月の新規登録')->assertSee('加盟金入金待ち');
        $this->actingAs($admin0, 'admin')->get('/admin')->assertOk()->assertSee('代理店の加盟金入金待ち');
        // An application made as L1 before the change cannot be approved as L1.
        $app = AgentApplication::firstOrFail();
        $app->update(['agent_rank_id' => $l1->id]);
        $admin = AdminUser::create(['name' => '運営', 'email' => 'ops@example.com', 'password' => 'x', 'role' => 'super']);
        $this->passSteps($admin);
        $this->actingAs($admin, 'admin')->get('/admin/agent-reviews/AR-1001')->assertOk()->assertSee('新規申込を終了しています');
        $this->actingAs($admin, 'admin')->post('/admin/agent-reviews/AR-1001/approve', ['agent_rank_id' => $l1->id])->assertSessionHasErrors('agent_rank_id');

        // Existing L1 agent: editing keeps L1.
        $agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => $l1->id, 'business_type' => 'corp', 'company' => '既存代理店', 'representative' => '既存 太郎',
            'email' => 'old@example.com', 'phone' => '03-0000-0000', 'address' => '東京都', 'status' => 'active']);
        $this->actingAs($admin, 'admin')->get("/admin/agents/{$agent->id}/edit")->assertOk()->assertSee('L1 ベーシック');
        $this->actingAs($admin, 'admin')->get('/admin/agents/create')->assertOk()->assertDontSee('L1 ベーシック');

        // The operator can reopen a rank; the last open rank cannot be closed.
        $this->actingAs($admin, 'admin')->put("/admin/masters/ranks/{$l1->id}/applications", ['accepts_applications' => '1'])->assertSessionHas('status');
        $this->assertTrue($l1->fresh()->accepts_applications);
        AgentRank::whereKeyNot($l2->id)->update(['accepts_applications' => false]);
        $this->actingAs($admin, 'admin')->put("/admin/masters/ranks/{$l2->id}/applications", ['accepts_applications' => '0'])->assertStatus(409);
    }
}
