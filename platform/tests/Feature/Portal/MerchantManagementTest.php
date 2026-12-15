<?php

namespace Tests\Feature\Portal;

use App\Mail\ApplicationMail;
use App\Mail\MerchantStatusMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentSettlement;
use App\Models\AuditLog;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\MerchantUser;
use App\Models\MonthClose;
use App\Models\RegistrationDocument;
use App\Models\Terminal;
use App\Models\TerminalToken;
use App\Models\TermsVersion;
use App\Notifications\InvitationNotification;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MerchantManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(MasterSeeder::class);
        TermsVersion::create(['kind' => 'merchant', 'version' => '第1.0版', 'body' => "第1条\n本文", 'effective_at' => now()->subDay()]);
    }

    /** Drives the latest application through the three review steps and returns the merchant it issued. */
    private function approveLatest(): Merchant
    {
        $app = MerchantApplication::latest('id')->firstOrFail();
        $super = AdminUser::firstOrCreate(['email' => 'super@example.com'], ['name' => 's', 'password' => 'correct-horse-42', 'role' => 'super']);
        $this->actingAs($super, 'admin')->post("/admin/reviews/{$app->public_id}/documents", ['doc' => $app->documents->mapWithKeys(fn ($d) => [$d->id => 'accepted'])->all()]);
        $this->actingAs($super, 'admin')->post("/admin/reviews/{$app->public_id}/screen", ['screening' => 'ok', 'industry_check' => 'ok']);
        $this->actingAs($super, 'admin')->post("/admin/reviews/{$app->public_id}/approve")->assertRedirect();

        return Merchant::latest('id')->firstOrFail();
    }

    private function admin(string $role = 'admin'): AdminUser
    {
        return AdminUser::create(['name' => $role, 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    private function form(array $over = []): array
    {
        return $over + [
            'business_type' => 'corp', 'company' => '株式会社みなと', 'store_name' => '喫茶みなと', 'industry' => 'food', 'usage' => 'both',
            'representative' => '山田 太郎', 'email' => 'Owner@Example.com', 'phone' => '03-1234-5678', 'postal_code' => '1000001',
            'address' => '東京都千代田区1-1', 'payment_mode' => 'normal', 'fee_payer' => 'merchant',
            'enabled_currencies' => ['BTC', 'ETH', 'XRP'], 'consent' => '1', 'consent_read' => '1', 'merchant_terms' => '1', 'merchant_terms_read' => '1', 'id_type' => 'mynumber',
            'identity' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'),
        ];
    }

    public function test_proxy_entry_goes_through_review_with_its_documents(): void
    {
        Notification::fake();
        Mail::fake();
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->get('/admin/merchants/create')->assertOk()->assertSee('履歴事項全部証明書（任意）')->assertSee('multipart/form-data', false);
        $this->actingAs($admin, 'admin')->post('/admin/merchants', $this->form(['registration' => UploadedFile::fake()->create('touki.pdf', 50, 'application/pdf'),
            'fee_payer' => 'customer', 'payment_mode' => 'speed', 'bank_name' => 'みなと銀行', 'bank_code' => '0001', 'bank_branch' => '本店', 'branch_code' => '001',
            'bank_type' => 'ordinary', 'bank_number' => '1234567', 'bank_holder' => 'ヤマダ タロウ']))->assertRedirect('/admin/reviews/R-1001');

        // nothing is issued before the review
        $this->assertSame(0, Merchant::count());
        $this->assertSame(0, MerchantUser::count());
        $app = MerchantApplication::firstOrFail();
        $this->assertSame(['proxy', 'documents', $admin->id], [$app->source, $app->status, $app->created_by]);
        $this->assertSame([['identity', 'mynumber'], ['registration', null]], $app->documents()->orderBy('id')->get()->map(fn ($d) => [$d->kind, $d->id_type])->all());
        Mail::assertSent(ApplicationMail::class, fn ($m) => $m->kind === 'received' && $m->hasTo('owner@example.com'));
        $this->actingAs($admin, 'admin')->get('/admin/reviews/R-1001')->assertOk()->assertSee('管理画面で代理入力')->assertSee('本人確認書類（代表者）：マイナンバーカード')
            ->assertSee('スピードモード')->assertDontSee('1234567');
        // a second entry with the same e-mail is refused while the first is under review
        $this->actingAs($admin, 'admin')->post('/admin/merchants', $this->form())->assertSessionHasErrors('email');

        $m = $this->approveLatest();
        $this->assertSame(['customer', 'speed', '1234567'], [$m->fee_payer, $m->payment_mode, $m->bank_account['number']]);
        $this->assertTrue(AuditLog::where('action', 'merchant.created')->first()->after['terms_consent']['proxy']);
        $this->actingAs($admin, 'admin')->get('/admin/merchants/'.$m->id)->assertOk()->assertSee('本人確認書類（代表者）：マイナンバーカード')->assertSee('申込 R-1001');

        // documents added later on the merchant (admins / reviewers only)
        $viewer = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($admin, 'admin')->post('/admin/merchants/'.$m->id.'/documents', ['kind' => 'identity', 'file' => UploadedFile::fake()->create('new.pdf', 50, 'application/pdf')])
            ->assertSessionHasErrors('id_type');
        $this->actingAs($admin, 'admin')->post('/admin/merchants/'.$m->id.'/documents', ['kind' => 'identity', 'id_type' => 'license',
            'file' => UploadedFile::fake()->create('new.pdf', 50, 'application/pdf')])->assertSessionHas('status');
        $doc = RegistrationDocument::where('merchant_id', $m->id)->firstOrFail();
        $this->actingAs($admin, 'admin')->get('/admin/registration-documents/'.$doc->id)->assertOk();
        $this->assertTrue(AuditLog::where('action', 'document.viewed')->exists());
        $this->actingAs($viewer, 'admin')->get('/admin/registration-documents/'.$doc->id)->assertForbidden();
        $this->actingAs($viewer, 'admin')->get('/admin/merchants/'.$m->id)->assertOk()->assertDontSee('/admin/registration-documents/', false);
        $this->actingAs($viewer, 'admin')->post('/admin/merchants/'.$m->id.'/documents', ['kind' => 'registration',
            'file' => UploadedFile::fake()->create('t.pdf', 50, 'application/pdf')])->assertForbidden();
    }

    public function test_proxy_registration_creates_the_merchant_and_its_owner_and_sends_the_invitation(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->post('/admin/merchants', $this->form(['consent' => null]))->assertSessionHasErrors('consent');
        $this->actingAs($admin, 'admin')->post('/admin/merchants', $this->form(['identity' => null]))->assertSessionHasErrors('identity');
        $this->actingAs($admin, 'admin')->post('/admin/merchants', $this->form(['agent_code' => 'A-999']))->assertSessionHasErrors('agent_code');

        $this->actingAs($admin, 'admin')->post('/admin/merchants', $this->form())->assertRedirect('/admin/reviews/R-1001');
        $m = $this->approveLatest();
        $this->assertSame('M-0001', $m->code);
        $this->assertSame('100-0001', $m->postal_code);
        $this->assertSame(['BTC', 'ETH', 'XRP'], $m->enabled_currencies);
        $owner = MerchantUser::firstOrFail();
        $this->assertSame(['owner@example.com', 'owner', '山田 太郎'], [$owner->email, $owner->role, $owner->name]);
        Notification::assertSentTo($owner, InvitationNotification::class, function ($n) use ($owner) {
            $mail = $n->toMail($owner);
            $html = $mail->render();

            return str_contains($html, 'M-0001') && str_contains($html, 'パスワードを設定する');
        });
        $this->assertSame('R-1001', AuditLog::where('action', 'merchant.created')->first()->after['terms_consent']['application']);

        // codes count up; the login e-mail must be unique
        $this->actingAs($admin, 'admin')->post('/admin/merchants', $this->form(['email' => 'owner@example.com']))->assertSessionHasErrors('email');
        $this->actingAs($admin, 'admin')->post('/admin/merchants', $this->form(['email' => 'second@example.com', 'store_name' => '二号店']));
        $this->approveLatest();
        $this->assertSame('M-0002', Merchant::where('store_name', '二号店')->value('code'));

        $this->actingAs($admin, 'admin')->get('/admin/merchants')->assertOk()->assertSee('M-0001')->assertSee('二号店');
        $this->actingAs($admin, 'admin')->get("/admin/merchants/{$m->id}")->assertOk()->assertSee('owner@example.com')->assertSee('アカウント発行');
    }

    public function test_agent_code_links_the_referrer(): void
    {
        Notification::fake();
        $rank = AgentRank::firstOrFail();
        $agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => $rank->id, 'business_type' => 'corp', 'company' => '代理店', 'representative' => 'x', 'email' => 'a@example.com', 'phone' => '03-0000-0000']);
        $this->actingAs($this->admin(), 'admin')->post('/admin/merchants', $this->form(['agent_code' => 'A-001']));
        $this->assertSame($agent->id, $this->approveLatest()->agent_id);
    }

    public function test_edit_logs_only_changed_fields(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->post('/admin/merchants', $this->form());
        $m = $this->approveLatest();
        $this->actingAs($admin, 'admin')->put("/admin/merchants/{$m->id}", $this->form(['store_name' => '喫茶みなと 本店', 'payment_mode' => 'security', 'consent' => null]))
            ->assertRedirect("/admin/merchants/{$m->id}");
        $log = AuditLog::where('action', 'merchant.updated')->firstOrFail();
        $this->assertSame(['store_name' => '喫茶みなと 本店', 'payment_mode' => 'security'], $log->after);
        $this->assertSame('security', $m->fresh()->payment_mode);
    }

    public function test_suspension_blocks_login_and_terminals_and_notifies(): void
    {
        Notification::fake();
        Mail::fake();
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->post('/admin/merchants', $this->form());
        $m = $this->approveLatest();
        $t = Terminal::create(['serial' => 'Z1', 'device_no' => 'T-00001', 'merchant_id' => $m->id, 'status' => 'active']);
        $token = TerminalToken::issue($t);

        $this->actingAs($admin, 'admin')->post("/admin/merchants/{$m->id}/suspend")->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'admin')->post("/admin/merchants/{$m->id}/suspend", ['reason' => '利用料の未払い'])->assertRedirect();
        $this->assertSame('suspended', $m->fresh()->status);
        Mail::assertSent(MerchantStatusMail::class, fn ($mail) => $mail->suspended && $mail->hasTo('owner@example.com'));
        $this->getJson('/api/terminal/v1/config', ['Authorization' => 'Bearer '.$token])->assertStatus(403)->assertJsonPath('error.code', 'merchant_suspended');
        $this->assertFalse(MerchantUser::firstOrFail()->canLogIn());

        $this->actingAs($admin, 'admin')->post("/admin/merchants/{$m->id}/resume", ['reason' => '入金を確認'])->assertRedirect();
        $this->assertSame('active', $m->fresh()->status);
        $this->getJson('/api/terminal/v1/config', ['Authorization' => 'Bearer '.$token])->assertOk();
    }

    public function test_roles(): void
    {
        Notification::fake();
        $this->actingAs($this->admin('reviewer'), 'admin')->post('/admin/merchants', $this->form())->assertRedirect();
        $m = $this->approveLatest();
        $viewer = $this->admin('viewer');
        $this->actingAs($viewer, 'admin')->get('/admin/merchants')->assertOk()->assertDontSee('加盟店を代理登録')->assertDontSee('加盟店の代理登録');
        $this->actingAs($viewer, 'admin')->get("/admin/merchants/{$m->id}")->assertOk()->assertDontSee('利用停止');
        $this->actingAs($viewer, 'admin')->get('/admin/merchants/create')->assertForbidden();
        $this->actingAs($viewer, 'admin')->post("/admin/merchants/{$m->id}/suspend", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->admin('accounting'), 'admin')->put("/admin/merchants/{$m->id}", $this->form())->assertForbidden();
        $this->actingAs(AdminUser::where('role', 'reviewer')->first(), 'admin')->post("/admin/merchants/{$m->id}/suspend", ['reason' => 'x'])->assertForbidden();
    }

    public function test_merchant_and_agent_lists_filter_and_export_csv_without_bank(): void
    {
        Notification::fake();
        $rank = AgentRank::firstOrFail();
        $agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => $rank->id, 'business_type' => 'corp', 'company' => '代理店', 'representative' => 'x', 'email' => 'a@example.com', 'phone' => '03-0000-0000']);
        $this->actingAs($this->admin(), 'admin')->post('/admin/merchants', $this->form(['agent_code' => 'A-001']));
        $m = $this->approveLatest();
        $other = Merchant::create($m->only(['business_type', 'company', 'usage', 'representative', 'email', 'phone', 'enabled_currencies'])
            + ['code' => 'M-9999', 'store_name' => '別業種の店', 'industry' => $m->industry === 'food' ? 'beauty' : 'food']);

        $viewer = $this->admin('viewer');
        $this->actingAs($viewer, 'admin')->get('/admin/merchants?industry='.$m->industry)->assertOk()->assertSee($m->code)->assertDontSee('M-9999');
        $this->actingAs($viewer, 'admin')->get('/admin/merchants?agent=NONE')->assertOk()->assertSee('M-9999')->assertDontSee('>'.$m->code.'<', false);
        $this->actingAs($viewer, 'admin')->get('/admin/merchants?agent=a-001')->assertOk()->assertSee($m->code)->assertDontSee('M-9999');

        $csv = $this->actingAs($viewer, 'admin')->get('/admin/merchants.csv?agent=A-001')->assertOk()->streamedContent();
        $this->assertStringContainsString($m->code, $csv);
        $this->assertStringContainsString('A-001', $csv);
        $this->assertStringNotContainsString('M-9999', $csv);
        $this->assertStringNotContainsString('口座', $csv);
        $this->assertDatabaseHas('audit_logs', ['action' => 'merchants.exported']);

        $csv = $this->actingAs($viewer, 'admin')->get('/admin/agents.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('A-001', $csv);
        $this->assertStringNotContainsString('口座', $csv);
        $this->assertStringContainsString(',1,', $csv);
        $this->assertDatabaseHas('audit_logs', ['action' => 'agents.exported']);
        $this->assertSame($agent->id, $m->agent_id);
        $this->assertNotNull($other->id);
    }

    public function test_detail_pages_have_tabs_for_invoices_settlements_and_changes(): void
    {
        Notification::fake();
        $rank = AgentRank::firstOrFail();
        $agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => $rank->id, 'business_type' => 'corp', 'company' => '代理店', 'representative' => 'x', 'email' => 'a@example.com', 'phone' => '03-0000-0000']);
        $this->actingAs($this->admin(), 'admin')->post('/admin/merchants', $this->form(['agent_code' => 'A-001']));
        $m = $this->approveLatest();
        $close = MonthClose::create(['period' => '2026-11', 'status' => 'confirmed', 'rates' => [], 'rates_fetched_at' => now()]);
        FeeInvoice::create(['number' => 'INV-2611-0009', 'merchant_id' => $m->id, 'month_close_id' => $close->id, 'period' => '2026-11', 'lines' => [], 'issuer' => [],
            'subtotal_jpy' => 1000, 'tax_rate' => '0.1', 'tax_jpy' => 100, 'total_jpy' => 1100, 'issued_on' => today(), 'due_on' => today()->addMonth(), 'status' => 'unpaid']);
        AgentSettlement::create(['number' => 'PN-2611-0009', 'agent_id' => $agent->id, 'period' => '2026-11', 'rank' => [], 'terminal_amount' => 0, 'continuing_amount' => 500,
            'referral_amount' => 0, 'monthly_fee' => 0, 'net' => 500, 'kind' => 'payout', 'details' => [], 'issuer' => [], 'issued_on' => today(), 'due_on' => today()->addMonth(), 'status' => 'unpaid']);

        $viewer = $this->admin('viewer');
        $this->actingAs($viewer, 'admin')->get("/admin/merchants/{$m->id}")->assertOk()->assertSee('利用料・請求')->assertSee('INV-2611-0009')->assertSee('変更申請はありません。');
        $this->actingAs($viewer, 'admin')->get("/admin/agents/{$agent->id}")->assertOk()->assertSee('報酬・精算')->assertSee('PN-2611-0009')
            ->assertSee($m->code)->assertDontSee('準備中');
    }
}
