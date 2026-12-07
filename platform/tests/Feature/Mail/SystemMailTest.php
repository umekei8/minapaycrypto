<?php

namespace Tests\Feature\Mail;

use App\Mail\LoginCodeMail;
use App\Mail\PasswordLinkMail;
use App\Mail\SecurityNoticeMail;
use App\Mail\WalletCodeMail;
use App\Support\Portal;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class SystemMailTest extends TestCase
{
    public static function mails(): array
    {
        return [
            'login code' => [fn () => new LoginCodeMail(Portal::Merchant, '山田', '123456', 10), ['123456', '確認コード']],
            'security notice' => [fn () => new SecurityNoticeMail(Portal::Admin, '佐藤', 'パスワードの再設定', '203.0.113.1', '2026-12-07 10:00'), ['パスワードの再設定', '203.0.113.1']],
            'wallet code' => [fn () => new WalletCodeMail('山田', 'BTC', '654321', 15), ['654321', 'BTC']],
            'invitation' => [fn () => new PasswordLinkMail(Portal::Admin, '佐藤', 'https://example.test/reset/abc?email=a%40b.c&invite=1', true, 72), ['パスワードを設定する', '72時間']],
            'reset' => [fn () => new PasswordLinkMail(Portal::Agent, '鈴木', 'https://example.test/reset/xyz', false, 60), ['パスワードを再設定する', '60分']],
        ];
    }

    #[DataProvider('mails')]
    public function test_html_with_embedded_logo_and_a_text_copy(\Closure $make, array $expect): void
    {
        config(['mail.default' => 'array']);
        Mail::to('user@example.com')->send($make());
        /** @var Email $email */
        $email = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

        $html = $email->getHtmlBody();
        $text = $email->getTextBody();
        $this->assertStringContainsString('<img src="cid:', $html);
        $this->assertCount(1, array_filter($email->getAttachments(), fn ($a) => $a->getContentType() === 'image/png'));
        $this->assertStringNotContainsString('<', $text);
        foreach ($expect as $s) {
            $this->assertStringContainsString($s, $html);
            $this->assertStringContainsString($s, $text);
        }
        // URLs keep their "&" in the text part.
        $this->assertStringNotContainsString('&amp;', $text);
    }
}
