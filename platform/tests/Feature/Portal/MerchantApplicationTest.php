<?php

namespace Tests\Feature\Portal;

use App\Mail\ApplicationMail;
use App\Mail\TerminalShipmentMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\MerchantUser;
use App\Models\TerminalShipment;
use App\Models\TermsVersion;
use App\Notifications\InvitationNotification;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MerchantApplicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
        Storage::fake('local');
        Mail::fake();
        Notification::fake();
        // The draft terms registered by migration; these tests manage terms themselves.
        $this->assertSame('第0.91版（案）', TermsVersion::current('merchant')->version);
        TermsVersion::query()->delete();
    }

    private function admin(string $role = 'reviewer'): AdminUser
    {
        return AdminUser::create(['name' => $role, 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    private function terms(): TermsVersion
    {
        return TermsVersion::create(['kind' => 'merchant', 'version' => '第1.0版', 'body' => "第1条\n本文", 'effective_at' => now()->subDay()]);
    }

    private function form(TermsVersion $terms, array $over = []): array
    {
        return $over + [
            'usage' => 'both', 'business_type' => 'sole', 'company' => '凪', 'store_name' => 'ネイルサロン凪', 'industry' => 'beauty',
            'representative' => '山田 花子', 'email' => 'Hana@Example.com', 'phone' => '090-1234-5678', 'postal_code' => '1500001',
            'address' => '東京都渋谷区1-1', 'monthly_volume' => '10to50', 'terminal_count' => '1',
            'id_type' => 'passport', 'identity' => UploadedFile::fake()->create('id.pdf', 200, 'application/pdf'),
            'registration' => UploadedFile::fake()->image('kaigyo.png'),
            'consent' => '1', 'consent_read' => '1', 'merchant_terms' => '1', 'merchant_terms_read' => '1', 'terms_version' => (string) $terms->id,
        ];
    }

    private function apply(array $over = []): MerchantApplication
    {
        $this->post('/merchant/apply', $this->form(TermsVersion::current('merchant') ?? $this->terms(), $over))->assertRedirect('/merchant/apply/done');

        return MerchantApplication::latest('id')->firstOrFail();
    }

    public function test_the_form_is_closed_until_merchant_terms_exist(): void
    {
        $this->get('/merchant/apply')->assertOk()->assertSee('準備中')->assertDontSee('申し込む');
        $this->get('/terms/merchant')->assertOk()->assertSee('準備中');
        $this->post('/merchant/apply', [])->assertNotFound();

        $this->terms();
        $this->get('/merchant/apply?ref=A-001&type=online')->assertOk()->assertSee('申し込む')->assertSee('value="A-001"', false);
        $this->get('/terms/merchant')->assertOk()->assertSee('第1.0版')->assertSee('本文');
    }

    public function test_an_application_is_stored_with_its_documents_and_consent_and_mailed(): void
    {
        $terms = $this->terms();
        $this->post('/merchant/apply', $this->form($terms, ['consent' => null]))->assertSessionHasErrors('consent');
        $this->post('/merchant/apply', $this->form($terms, ['consent_read' => null]))->assertSessionHasErrors('consent_read');   // terms not read to the end
        $this->get('/merchant/apply')->assertSee('data-terms-box', false)->assertSee('最後までスクロール');
        $this->post('/merchant/apply', $this->form($terms, ['agent_code' => 'A-999']))->assertSessionHasErrors('agent_code');
        $this->post('/merchant/apply', $this->form($terms, ['terms_version' => '999']))->assertSessionHasErrors('terms_version');
        $this->post('/merchant/apply', $this->form($terms, ['identity' => UploadedFile::fake()->create('x.exe', 10)]))->assertSessionHasErrors('identity');
        $this->post('/merchant/apply', $this->form($terms, ['identity' => null]))->assertSessionHasErrors('identity');
        $this->post('/merchant/apply', $this->form($terms, ['id_type' => null]))->assertSessionHasErrors('id_type');
        $this->get('/merchant/apply')->assertSee('履歴事項全部証明書（任意）')->assertSee('パスポート');
        $this->assertSame(0, MerchantApplication::count());

        $rank = AgentRank::firstOrFail();
        $agent = Agent::create(['code' => 'A-002', 'agent_rank_id' => $rank->id, 'business_type' => 'corp', 'company' => '代理店', 'representative' => 'x', 'email' => 'a@example.com', 'phone' => '03-0000-0000']);
        $app = $this->apply(['agent_code' => 'a-002']);
        $this->assertSame(['R-1001', 'documents', 'hana@example.com', '150-0001', $agent->id, $terms->id, 1],
            [$app->public_id, $app->status, $app->email, $app->postal_code, $app->agent_id, $app->terms_version_id, $app->terminal_count]);
        $this->assertNotNull($app->terms_agreed_at);
        $this->assertCount(2, $app->documents);
        foreach ($app->documents as $d) {
            Storage::disk('local')->assertExists($d->path);
            $this->assertStringStartsWith('applications/R-1001/', $d->path);
        }
        Mail::assertSent(ApplicationMail::class, fn ($m) => $m->kind === 'received' && $m->hasTo('hana@example.com'));

        // online only: no terminal count; the honeypot silently drops bots
        $this->assertNull($this->apply(['usage' => 'online', 'terminal_count' => null])->terminal_count);
        $this->post('/merchant/apply', $this->form($terms, ['website_confirm' => 'x']))->assertRedirect('/merchant/apply/done');
        $this->assertSame(2, MerchantApplication::count());
    }

    public function test_documents_are_admin_only_and_returned_documents_can_be_resubmitted_by_signed_link(): void
    {
        $app = $this->apply();
        [$id, $reg] = $app->documents()->orderBy('id')->get()->all();
        $this->get("/admin/reviews/{$app->public_id}/documents/{$id->id}")->assertRedirect();
        $viewer = $this->admin('viewer');
        $this->actingAs($viewer, 'admin')->get("/admin/reviews/{$app->public_id}")->assertOk()->assertSee('ネイルサロン凪')->assertDontSee('ステップ1を確定');
        // identity documents: super, admin and reviewer only, the same as on the merchant and agent screens
        $this->actingAs($viewer, 'admin')->get("/admin/reviews/{$app->public_id}/documents/{$id->id}")->assertForbidden();
        $this->actingAs($this->admin('accounting'), 'admin')->get("/admin/reviews/{$app->public_id}/documents/{$id->id}")->assertForbidden();
        $this->assertFalse(AuditLog::where('action', 'application.document_viewed')->exists());
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->get("/admin/reviews/{$app->public_id}/documents/{$id->id}")->assertOk();
        $this->assertTrue(AuditLog::where('action', 'application.document_viewed')->exists());
        $this->actingAs($viewer, 'admin')->post("/admin/reviews/{$app->public_id}/documents", ['doc' => [$id->id => 'accepted', $reg->id => 'accepted']])->assertForbidden();

        $this->actingAs($admin, 'admin')->post("/admin/reviews/{$app->public_id}/documents", ['doc' => [$id->id => 'accepted']])->assertSessionHasErrors('doc');
        $this->actingAs($admin, 'admin')->post("/admin/reviews/{$app->public_id}/documents", ['doc' => [$id->id => 'accepted', $reg->id => 'returned']])->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'admin')->post("/admin/reviews/{$app->public_id}/documents", ['doc' => [$id->id => 'accepted', $reg->id => 'returned'], 'reason' => '文字が読めません']);
        $this->assertSame('incomplete', $app->fresh()->status);
        $url = null;
        Mail::assertSent(ApplicationMail::class, function ($m) use (&$url) {
            $url = $m->url;

            return $m->kind === 'documents' && str_contains($m->render(), '文字が読めません');
        });

        auth('admin')->logout();
        $this->get("/merchant/apply/{$app->public_id}/documents")->assertForbidden();   // unsigned
        $this->get($url)->assertOk()->assertSee('履歴事項全部証明書')->assertDontSee('本人確認書類（代表者）');
        $old = $reg->path;
        $this->post(\URL::temporarySignedRoute('merchant.apply.resubmit', now()->addHour(), ['application' => $app]),
            ['doc_'.$reg->id => UploadedFile::fake()->create('new.pdf', 100, 'application/pdf')])->assertRedirect('/merchant/apply/done');
        Storage::disk('local')->assertMissing($old);
        $this->assertSame(['documents', 'pending', 'accepted'], [$app->fresh()->status, $reg->fresh()->status, $id->fresh()->status]);
        $this->get($url)->assertStatus(410);
    }

    public function test_the_three_steps_issue_the_merchant_and_rejection_mails_the_applicant(): void
    {
        $app = $this->apply();
        $admin = $this->admin();
        $docs = $app->documents->mapWithKeys(fn ($d) => [$d->id => 'accepted'])->all();
        $this->actingAs($admin, 'admin')->post("/admin/reviews/{$app->public_id}/approve")->assertStatus(409);
        $this->actingAs($admin, 'admin')->post("/admin/reviews/{$app->public_id}/documents", ['doc' => $docs]);
        $this->assertSame('review', $app->fresh()->status);

        $this->actingAs($admin, 'admin')->post("/admin/reviews/{$app->public_id}/screen", ['screening' => 'more', 'industry_check' => 'ok']);
        $this->assertSame('review', $app->fresh()->status);
        $this->actingAs($admin, 'admin')->post("/admin/reviews/{$app->public_id}/screen", ['screening' => 'ok', 'industry_check' => 'ok', 'review_memo' => 'OK']);
        $this->assertSame('contract', $app->fresh()->status);

        $res = $this->actingAs($admin, 'admin')->post("/admin/reviews/{$app->public_id}/approve");
        $m = Merchant::firstOrFail();
        $res->assertRedirect('/admin/merchants/'.$m->id);
        $this->assertSame(['ネイルサロン凪', 'active', 'both', 'hana@example.com'], [$m->store_name, $m->status, $m->usage, $m->email]);
        $this->assertNotEmpty($m->enabled_currencies);
        $owner = MerchantUser::firstOrFail();
        $this->assertSame(['owner', '山田 花子'], [$owner->role, $owner->name]);
        Notification::assertSentTo($owner, InvitationNotification::class);
        $app->refresh();
        $this->assertSame(['approved', $m->id], [$app->status, $app->merchant_id]);
        $this->assertSame('R-1001', AuditLog::where('action', 'merchant.created')->first()->after['terms_consent']['application']);
        // a terminal user: a shipping instruction is created (no referring agent: from the operator's stock, no mail)
        $sh = TerminalShipment::firstOrFail();
        $this->assertSame([$m->id, null, 1, 'application', 'requested'], [$sh->merchant_id, $sh->agent_id, $sh->quantity, $sh->source, $sh->status]);
        Mail::assertNotSent(TerminalShipmentMail::class);
        $this->actingAs($admin, 'admin')->get("/admin/reviews/{$app->public_id}")->assertOk()->assertSee('発行済み')->assertSee('加盟店コード発行・アカウント通知');

        // a second application with the same e-mail cannot be issued; it can be rejected
        $dup = $this->apply();
        $dup->update(['status' => 'contract']);
        $this->actingAs($admin, 'admin')->post("/admin/reviews/{$dup->public_id}/approve")->assertSessionHasErrors('approve');
        $this->actingAs($admin, 'admin')->post("/admin/reviews/{$dup->public_id}/reject", ['reason' => '重複'])->assertRedirect();
        $this->assertSame('rejected', $dup->fresh()->status);
        Mail::assertSent(ApplicationMail::class, fn ($m) => $m->kind === 'rejected' && ! str_contains($m->render(), '重複'));
        $this->actingAs($admin, 'admin')->post("/admin/reviews/{$dup->public_id}/reject", ['reason' => 'x'])->assertStatus(409);
        $this->actingAs($admin, 'admin')->get('/admin/reviews?status=rejected')->assertOk()->assertSee($dup->public_id)->assertDontSee('R-1001');
    }

    public function test_an_open_application_can_be_corrected_with_a_reason_and_only_field_names_are_logged(): void
    {
        $app = $this->apply();
        MerchantUser::create(['merchant_id' => Merchant::create(['code' => 'M-9', 'business_type' => 'corp', 'company' => 'x', 'store_name' => 'x',
            'industry' => 'retail', 'representative' => 'x', 'email' => 'hana@example.com', 'phone' => '0300000000', 'address' => 'x', 'usage' => 'online', 'enabled_currencies' => ['BTC'], 'status' => 'active'])->id,
            'name' => 'x', 'email' => 'hana@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->get("/admin/reviews/{$app->public_id}")->assertOk()->assertSee('既存ユーザーと重複')->assertSee('修正');
        $this->actingAs($admin, 'admin')->get("/admin/reviews/{$app->public_id}/edit")->assertOk()->assertSee('hana@example.com');

        $form = ['usage' => 'both', 'business_type' => 'sole', 'company' => '凪', 'store_name' => 'ネイルサロン凪 渋谷', 'industry' => 'beauty',
            'representative' => '山田 花子', 'email' => 'Hana2@Example.com', 'phone' => '090-1234-5678', 'postal_code' => '1500001',
            'address' => '東京都渋谷区1-1', 'monthly_volume' => '10to50', 'terminal_count' => '2'];
        $this->actingAs($admin, 'admin')->put("/admin/reviews/{$app->public_id}", $form)->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'admin')->put("/admin/reviews/{$app->public_id}", ['terminal_count' => ''] + $form + ['reason' => 'x'])->assertSessionHasErrors('terminal_count');
        $this->actingAs($admin, 'admin')->put("/admin/reviews/{$app->public_id}", $form + ['reason' => '電話で訂正'])
            ->assertRedirect("/admin/reviews/{$app->public_id}");
        $app->refresh();
        $this->assertSame(['hana2@example.com', 'ネイルサロン凪 渋谷', 2, '150-0001'], [$app->email, $app->store_name, $app->terminal_count, $app->postal_code]);
        $log = AuditLog::where('action', 'application.edited')->firstOrFail();
        $this->assertSame(['store_name', 'email', 'terminal_count'], $log->after['fields']);
        $this->assertNull($log->before);
        $this->assertSame('電話で訂正', $log->reason);
        $this->assertStringNotContainsString('hana2', json_encode($log->after));
        $this->actingAs($admin, 'admin')->get("/admin/reviews/{$app->public_id}")->assertSee('申込内容を修正')->assertSee('店舗名・メール・端末台数')->assertDontSee('既存ユーザーと重複');

        // online only: no terminals; unchanged input changes nothing
        $this->actingAs($admin, 'admin')->put("/admin/reviews/{$app->public_id}", ['usage' => 'online', 'terminal_count' => ''] + $form + ['reason' => 'x']);
        $this->assertNull($app->fresh()->terminal_count);
        $this->actingAs($admin, 'admin')->put("/admin/reviews/{$app->public_id}", ['usage' => 'online', 'terminal_count' => ''] + $form + ['reason' => 'x'])
            ->assertSessionHas('status', '変更はありませんでした。');
        $this->assertSame(2, AuditLog::where('action', 'application.edited')->count());

        // viewers cannot edit; closed applications cannot be edited
        $viewer = $this->admin('viewer');
        $this->actingAs($viewer, 'admin')->get("/admin/reviews/{$app->public_id}/edit")->assertForbidden();
        $app->update(['status' => 'rejected']);
        $this->actingAs($admin, 'admin')->put("/admin/reviews/{$app->public_id}", $form + ['reason' => 'x'])->assertStatus(409);
    }

    public function test_terms_are_versioned_and_versions_in_force_are_locked(): void
    {
        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/terms/create')->assertForbidden();
        $super = $this->admin('super');
        $this->actingAs($super, 'admin')->post('/admin/terms', ['kind' => 'merchant', 'version' => '第1.0版', 'body' => "第1条\r\nA", 'effective_at' => today()->toDateString()])
            ->assertRedirect('/admin/terms');
        $t = TermsVersion::firstOrFail();
        $this->assertSame("第1条\nA", $t->body);
        $this->assertSame($t->id, TermsVersion::current('merchant')->id);
        $this->actingAs($super, 'admin')->get("/admin/terms/{$t->id}/edit")->assertStatus(409);
        $this->actingAs($super, 'admin')->post('/admin/terms', ['kind' => 'merchant', 'version' => '第1.0版', 'body' => 'B', 'effective_at' => today()->addDay()->toDateString()])
            ->assertSessionHasErrors('version');
        $this->actingAs($super, 'admin')->post('/admin/terms', ['kind' => 'merchant', 'version' => '第1.1版', 'body' => 'B', 'effective_at' => today()->addDays(30)->toDateString()]);
        $next = TermsVersion::where('version', '第1.1版')->firstOrFail();
        $this->assertSame($t->id, TermsVersion::current('merchant')->id);
        $this->actingAs($super, 'admin')->put("/admin/terms/{$next->id}", ['kind' => 'merchant', 'version' => '第1.1版', 'body' => 'C', 'effective_at' => today()->addDays(30)->toDateString()])
            ->assertRedirect('/admin/terms');
        $this->assertSame('C', $next->fresh()->body);
        $this->actingAs($super, 'admin')->get('/admin/terms')->assertOk()->assertSee('施行中')->assertSee('施行前');
    }
}
