<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\MailLog;
use App\Models\MerchantUser;
use App\Models\PaymentLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class MailLogTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    /** A mail server that refuses every message, as an SMTP server answering 5xx would. */
    private function brokenMailer(): void
    {
        Mail::extend('broken', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('Expected response code "250" but got code "550", with message "550 5.7.1 rejected".');
            }

            public function __toString(): string
            {
                return 'broken://';
            }
        });
        config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);
        Mail::purge('broken');
    }

    private function admin(string $role = 'admin'): AdminUser
    {
        return AdminUser::create(['name' => '運営 太郎', 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    public function test_sent_mails_are_logged_and_a_test_mail_can_be_sent(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->post('/admin/mail-logs/test', ['to' => 'not-an-address'])->assertSessionHasErrors('to');
        $this->actingAs($admin, 'admin')->post('/admin/mail-logs/test', ['to' => 'check@example.com'])->assertSessionHas('status');

        $log = MailLog::firstOrFail();
        $this->assertSame(['TestMail', 'check@example.com', 'sent'], [$log->mailable, $log->to, $log->status]);
        $this->assertSame('【みなペイ Crypto】テストメール', $log->subject);
        $this->actingAs($admin, 'admin')->get('/admin/mail-logs')->assertOk()->assertSee('check@example.com')->assertSee('テスト送信')->assertSee('送信済');
        $this->actingAs($this->admin('viewer'), 'admin')->get('/admin/mail-logs')->assertForbidden();
    }

    public function test_a_refused_mail_is_logged_with_the_server_answer(): void
    {
        $this->brokenMailer();
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->post('/admin/mail-logs/test', ['to' => 'check@example.com'])->assertSessionHas('error');

        $log = MailLog::firstOrFail();
        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('550 5.7.1 rejected', $log->error);
        $this->actingAs($admin, 'admin')->get('/admin/mail-logs')->assertSee('失敗')->assertSee('550 5.7.1 rejected');
    }

    public function test_payment_link_mail_failure_keeps_the_link_and_tells_the_merchant(): void
    {
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $user = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
        $this->brokenMailer();

        $this->actingAs($user, 'merchant')->post('/merchant/links', ['amount_jpy' => 3240, 'title' => '講座', 'customer_email' => 'kana@example.com',
            'expires' => '3d', 'reusable' => '0', 'action' => 'send'])->assertRedirect('/merchant/links/L-0001')->assertSessionHas('error');
        $link = PaymentLink::firstOrFail();
        $this->assertSame(0, $link->send_count);
        $this->assertSame(['PaymentLinkMail', 'kana@example.com', 'failed'], [MailLog::first()->mailable, MailLog::first()->to, MailLog::first()->status]);
    }
}
