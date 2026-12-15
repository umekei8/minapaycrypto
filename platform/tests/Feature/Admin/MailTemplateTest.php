<?php

namespace Tests\Feature\Admin;

use App\Mail\MerchantStatusMail;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\MailTemplate;
use App\Models\Merchant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('ja');   // the operator's wording is Japanese; staff and merchant mails go out in it
    }

    private function admin(string $role = 'admin'): AdminUser
    {
        return AdminUser::create(['name' => '運営', 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    private function mail(): MerchantStatusMail
    {
        return new MerchantStatusMail(Merchant::make(['store_name' => '喫茶みなと', 'code' => 'M-0001']), true, '確認のため');
    }

    public function test_the_operator_rewords_a_mail_and_resets_it(): void
    {
        $admin = $this->admin();
        $url = '/admin/mail-templates/MerchantStatusMail/suspended';
        $this->actingAs($admin, 'admin')->get('/admin/mail-templates')->assertOk()->assertSee('加盟店の利用停止・再開')->assertSee('停止');
        $this->actingAs($admin, 'admin')->get($url)->assertOk()->assertSee('ご利用を停止しました')->assertSee('{店舗名}');

        $this->actingAs($admin, 'admin')->put($url, ['subject' => '【みなペイ Crypto】{不明} 停止', 'intro' => 'x'])->assertSessionHasErrors('subject');
        $this->actingAs($admin, 'admin')->put($url, [
            'subject' => '【みなペイ Crypto】{店舗名} 様のご利用を一時停止しました',
            'intro' => "{店舗名} 様のアカウントを一時停止しました。\n\n詳しくはサポートまでご連絡ください。",
            'outro' => 'ご不明な点は、運営までお問い合わせください。',   // same as built-in: kept as built-in
        ])->assertRedirect('/admin/mail-templates');

        $t = MailTemplate::firstOrFail();
        $this->assertNull($t->outro);
        $mail = $this->mail();
        $this->assertSame('【みなペイ Crypto】喫茶みなと 様のご利用を一時停止しました', $mail->envelope()->subject);
        $html = $mail->render();
        $this->assertStringContainsString('喫茶みなと 様のアカウントを一時停止しました。', $html);
        $this->assertStringContainsString('詳しくはサポートまでご連絡ください。', $html);
        $this->assertStringContainsString('確認のため', $html);   // the table is unchanged
        $this->assertTrue(AuditLog::where('action', 'mail_template.updated')->exists());

        // The other variant keeps the built-in wording.
        $resumed = new MerchantStatusMail(Merchant::make(['store_name' => '喫茶みなと', 'code' => 'M-0001']), false, 'r');
        $this->assertSame('【みなペイ Crypto】ご利用を再開しました', $resumed->envelope()->subject);

        $this->actingAs($this->admin('viewer'), 'admin')->put($url, ['subject' => 'x'])->assertForbidden();
        $this->actingAs($admin, 'admin')->put($url, [])->assertRedirect('/admin/mail-templates');
        $this->assertSame(0, MailTemplate::count());
        $this->assertSame('【みなペイ Crypto】ご利用を停止しました', $this->mail()->envelope()->subject);
        $this->actingAs($admin, 'admin')->get('/admin/mail-templates/MerchantStatusMail/nope')->assertNotFound();
        $this->actingAs($admin, 'admin')->get('/admin/mail-templates/SystemMail/default')->assertNotFound();
    }
}
