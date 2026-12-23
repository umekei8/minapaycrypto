<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\SentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Send history of e-mails (システム管理 → メール送信履歴). A row is written when a mail is handed to
 * the mailer and updated when the mail server accepted it; if sending throws, the error is kept.
 * "Accepted" means the mail left this server; delivery (spam filters) happens after that.
 */
class MailLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime', 'sent_at' => 'datetime'];

    public const HEADER = 'X-Minapay-Mail-Log';

    public const KEEP_DAYS = 90;

    public const STATUS = ['sending' => ['送信中', 'w'], 'sent' => ['送信済', 'ok'], 'failed' => ['失敗', 'r']];

    /** The row of the mail being sent right now in this process (sending is synchronous). */
    private static ?int $current = null;

    /** Short names of the mail kinds, for the list. */
    public const KINDS = [
        'PaymentLinkMail' => '決済リンク', 'PaymentReceiptMail' => '領収', 'PaymentNoticeMail' => '決済通知', 'PaymentAlertMail' => 'アラート',
        'MerchantInvoiceMail' => '請求書（加盟店発行）', 'LoginCodeMail' => 'ログインコード', 'SecurityNoticeMail' => 'セキュリティ通知', 'LoginEmailChangedMail' => 'ログイン用メールアドレスの変更',
        'PasswordLinkMail' => 'パスワード設定', 'TestMail' => 'テスト送信', 'InquiryMail' => 'お問い合わせ', 'InquiryReceivedMail' => 'お問い合わせ受付',
        'BusinessCardOrderMail' => '名刺の注文', 'BusinessCardOrderReceivedMail' => '名刺の受注',
        'TerminalOrderMail' => '端末の注文', 'OrderRefundMail' => '要返金の通知（運営）',
    ];

    public static function starting(Email $message, array $data): void
    {
        try {
            $to = implode(', ', array_map(fn (Address $a) => $a->getAddress(), $message->getTo()));
            $log = static::create([
                'mailable' => isset($data['__laravel_mailable']) ? class_basename($data['__laravel_mailable']) : null,
                'to' => mb_substr($to, 0, 254), 'subject' => mb_substr((string) $message->getSubject(), 0, 255), 'status' => 'sending', 'created_at' => now(),
            ]);
            $message->getHeaders()->addTextHeader(self::HEADER, (string) $log->id);
            self::$current = $log->id;
        } catch (Throwable) {
            self::$current = null;   // the log never stops a mail
        }
    }

    public static function sent(SentMessage $sent): void
    {
        try {
            $id = $sent->getOriginalMessage()->getHeaders()->get(self::HEADER)?->getBodyAsString();
            if ($id) {
                static::whereKey((int) $id)->update(['status' => 'sent', 'sent_at' => now(), 'message_id' => mb_substr((string) $sent->getMessageId(), 0, 255)]);
            }
        } catch (Throwable) {
        }
        self::$current = null;
    }

    /** Called from exception reporting when the mail server refused or could not be reached. */
    public static function failed(Throwable $e): void
    {
        if (! self::$current) {
            return;
        }
        try {
            static::whereKey(self::$current)->where('status', 'sending')
                ->update(['status' => 'failed', 'error' => mb_substr(class_basename($e).': '.$e->getMessage(), 0, 500)]);
        } catch (Throwable) {
        }
        self::$current = null;
    }

    public function kind(): string
    {
        return self::KINDS[$this->mailable] ?? ($this->mailable ?? '—');
    }

    public function statusBadge(): string
    {
        // A row still "sending" after a minute never got an answer: the process stopped while sending.
        $status = $this->status === 'sending' && $this->created_at->lt(now()->subMinute()) ? 'failed' : $this->status;
        [$label, $class] = self::STATUS[$status] ?? [$status, ''];

        return '<span class="b '.$class.'">'.e($label).'</span>';
    }
}
