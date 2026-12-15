<?php

namespace Tests\Feature\Portal;

use App\Mail\ChangeRequestMail;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\MerchantChangeRequest;
use App\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class MerchantProfileTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $owner;

    private MerchantUser $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMerchant();
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'owner@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $this->staff = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '佐藤', 'email' => 'staff@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $this->merchant->update(['address' => '東京都千代田区1-1']);
        Storage::fake('local');
        Mail::fake();
    }

    private function form(array $over = []): array
    {
        return $over + $this->merchant->only(['store_name', 'postal_code', 'address', 'phone', 'website', 'company', 'representative', 'email', 'usage', 'industry']);
    }

    public function test_plan_change_keeps_the_contract_and_the_referring_agent(): void
    {
        $this->merchant->update(['usage' => 'both']);
        $owner = $this->owner;
        $this->actingAs($owner, 'merchant')->post('/merchant/profile/change', $this->form(['usage' => 'online', 'reason' => '端末の利用をやめるため']))
            ->assertRedirect('/merchant/profile');
        $change = \App\Models\MerchantChangeRequest::latest('id')->firstOrFail();
        $this->assertSame(['usage' => ['both', 'online']], $change->fields);
        $this->actingAs($owner, 'merchant')->get('/merchant/profile')->assertSee('ご利用方法');
        $admin = \App\Models\AdminUser::create(['name' => 'a', 'email' => 'plan@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->actingAs($admin, 'admin')->get('/admin/reviews/changes/'.$change->id)->assertOk()->assertSee('端末＋オンライン')->assertSee('オンラインのみ');
        $agentId = $this->merchant->agent_id;
        $this->actingAs($admin, 'admin')->post('/admin/reviews/changes/'.$change->id.'/approve')->assertRedirect();
        $this->assertSame(['online', $agentId, $this->merchant->code], [$this->merchant->fresh()->usage, $this->merchant->fresh()->agent_id, $this->merchant->fresh()->code]);
    }

    public function test_owner_requests_a_change_and_an_operator_approves_it(): void
    {
        $this->actingAs($this->staff, 'merchant')->get('/merchant/profile')->assertOk()->assertSee('テスト店')->assertDontSee('/merchant/profile/change"', false);
        $this->actingAs($this->staff, 'merchant')->post('/merchant/profile/change', $this->form())->assertForbidden();

        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/change', $this->form())->assertSessionHasErrors('change');
        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/change', $this->form(['company' => '株式会社新']))->assertSessionHasErrors('document');
        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/change', $this->form(['phone' => '03-9999-9999', 'website' => 'https://shop.example.com', 'reason' => '移転']))
            ->assertRedirect('/merchant/profile');
        $c = MerchantChangeRequest::firstOrFail();
        $this->assertSame(['phone' => ['03-0000-0000', '03-9999-9999'], 'website' => [null, 'https://shop.example.com']], $c->fields);
        $this->assertSame('03-0000-0000', $this->merchant->fresh()->phone);   // not applied yet
        $this->actingAs($this->owner, 'merchant')->get('/merchant/profile')->assertSee('申請中')->assertDontSee('/merchant/profile/change"', false);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/profile/change')->assertRedirect('/merchant/profile');

        $viewer = AdminUser::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($viewer, 'admin')->get('/admin/reviews/changes')->assertOk()->assertSee('M-0001')->assertSee('電話番号');
        $this->actingAs($viewer, 'admin')->post("/admin/reviews/changes/{$c->id}/approve")->assertForbidden();
        $admin = AdminUser::create(['name' => '佐藤', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'reviewer']);
        $this->actingAs($admin, 'admin')->get("/admin/reviews/changes/{$c->id}")->assertOk()->assertSee('03-9999-9999')->assertSee('承認して反映');
        $this->actingAs($admin, 'admin')->post("/admin/reviews/changes/{$c->id}/approve")->assertRedirect();
        $m = $this->merchant->fresh();
        $this->assertSame(['03-9999-9999', 'https://shop.example.com'], [$m->phone, $m->website]);
        $this->assertSame('approved', $c->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'merchant.change_approved')->exists());
        Mail::assertSent(ChangeRequestMail::class, fn ($mail) => $mail->hasTo('shop@example.com') && str_contains($mail->render(), '反映しました'));
        $this->actingAs($admin, 'admin')->post("/admin/reviews/changes/{$c->id}/approve")->assertStatus(409);
    }

    public function test_rejection_needs_a_comment_and_owner_can_cancel_with_document(): void
    {
        $doc = UploadedFile::fake()->create('touki.pdf', 100, 'application/pdf');
        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/change', $this->form(['company' => '株式会社新', 'document' => $doc]))->assertSessionHasNoErrors();
        $c = MerchantChangeRequest::firstOrFail();
        Storage::disk('local')->assertExists($c->document_path);
        $admin = AdminUser::create(['name' => '佐藤', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->actingAs($admin, 'admin')->get("/admin/reviews/changes/{$c->id}/document")->assertOk();
        $this->actingAs($admin, 'admin')->post("/admin/reviews/changes/{$c->id}/reject")->assertSessionHasErrors('comment');
        $this->actingAs($admin, 'admin')->post("/admin/reviews/changes/{$c->id}/reject", ['comment' => '書類の会社名が読めません'])->assertRedirect();
        $this->assertSame(['rejected', '株式会社テスト'], [$c->fresh()->status, $this->merchant->fresh()->company]);
        Mail::assertSent(ChangeRequestMail::class, fn ($mail) => str_contains($mail->render(), '書類の会社名が読めません'));
        $this->actingAs($this->owner, 'merchant')->get('/merchant/profile')->assertSee('書類の会社名が読めません');

        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/change', $this->form(['company' => '株式会社新', 'document' => UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')]));
        $next = MerchantChangeRequest::latest('id')->firstOrFail();
        $this->actingAs($this->staff, 'merchant')->post("/merchant/profile/change/{$next->id}/cancel")->assertForbidden();
        $this->actingAs($this->owner, 'merchant')->post("/merchant/profile/change/{$next->id}/cancel")->assertRedirect('/merchant/profile');
        $this->assertSame('canceled', $next->fresh()->status);
        Storage::disk('local')->assertMissing($next->document_path);
    }

    public function test_validation_messages_are_japanese(): void
    {
        app()->setLocale('ja');
        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/change', $this->form(['address' => '', 'website' => 'x']))
            ->assertSessionHasErrors(['address' => '住所を入力してください。', 'website' => 'ウェブサイトは正しいURLの形式で入力してください。']);
    }

    public function test_settings_are_owner_only_and_apply_to_the_merchant(): void
    {
        $this->actingAs($this->staff, 'merchant')->get('/merchant/settings')->assertOk()->assertSee('オーナー権限のユーザーだけ');
        $this->actingAs($this->staff, 'merchant')->put('/merchant/settings', ['payment_mode' => 'speed', 'fee_payer' => 'customer', 'enabled_currencies' => ['BTC']])->assertForbidden();
        $this->actingAs($this->owner, 'merchant')->put('/merchant/settings', ['payment_mode' => 'speed', 'fee_payer' => 'customer', 'enabled_currencies' => []])->assertSessionHasErrors('enabled_currencies');
        $this->actingAs($this->owner, 'merchant')->put('/merchant/settings', ['payment_mode' => 'security', 'fee_payer' => 'customer', 'enabled_currencies' => ['XRP', 'BTC', 'DOGE']])->assertSessionHasErrors();
        $this->actingAs($this->owner, 'merchant')->put('/merchant/settings', ['payment_mode' => 'security', 'fee_payer' => 'customer', 'enabled_currencies' => ['XRP', 'BTC']])->assertSessionHas('status');
        $m = $this->merchant->fresh();
        $this->assertSame(['security', 'customer', ['BTC', 'XRP']], [$m->payment_mode, $m->fee_payer, $m->enabled_currencies]);
        $this->assertSame(['payment_mode', 'fee_payer', 'enabled_currencies'], array_keys(AuditLog::where('action', 'merchant.settings_updated')->first()->after));
    }

    public function test_payout_account_change_is_stored_encrypted_and_applied_on_approval(): void
    {
        $bank = ['change_bank' => '1', 'bank_name' => 'みなと銀行', 'bank_code' => '0001', 'bank_branch' => '本店', 'branch_code' => '001',
            'bank_type' => 'ordinary', 'bank_number' => '7654321', 'bank_holder' => 'カ）テスト'];
        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/change', $this->form($bank))->assertSessionHasErrors('document');
        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/change', $this->form(['bank_number' => '12'] + $bank))->assertSessionHasErrors('bank_number');
        $doc = UploadedFile::fake()->create('tsucho.pdf', 100, 'application/pdf');
        $this->actingAs($this->owner, 'merchant')->post('/merchant/profile/change', $this->form($bank + ['document' => $doc]))->assertSessionHasNoErrors();
        $c = MerchantChangeRequest::firstOrFail();
        $this->assertSame(['bank_account' => [null, 'みなと銀行 本店 普通 ****321']], $c->fields);
        $this->assertStringNotContainsString('7654321', (string) \DB::table('merchant_change_requests')->value('bank_account'));
        $this->actingAs($this->owner, 'merchant')->get('/merchant/profile')->assertSee('申請中')->assertDontSee('7654321');

        $admin = AdminUser::create(['name' => '佐藤', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'reviewer']);
        $this->actingAs($admin, 'admin')->get("/admin/reviews/changes/{$c->id}")->assertOk()->assertSee('7654321');
        $this->actingAs($admin, 'admin')->post("/admin/reviews/changes/{$c->id}/approve")->assertRedirect();
        $this->assertSame('7654321', $this->merchant->fresh()->bank_account['number']);
        $log = AuditLog::where('action', 'merchant.change_approved')->firstOrFail();
        $this->assertStringNotContainsString('7654321', json_encode([$log->before, $log->after]));
        Mail::assertSent(ChangeRequestMail::class, fn ($mail) => ! str_contains($mail->render(), '7654321'));
    }
}
