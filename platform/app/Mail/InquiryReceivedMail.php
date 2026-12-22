<?php

namespace App\Mail;

use App\Models\Inquiry;

/**
 * To the person who sent the corporate site's contact form: the inquiry was received.
 * Addressed by the name they entered. Their message is not repeated, so the form cannot be used
 * to send arbitrary text to someone else's address. Japanese pages get Japanese, others English.
 */
class InquiryReceivedMail extends SystemMail
{
    public const LABEL = 'お問い合わせの受付（Webサイト）';

    public const RECIPIENT = 'お問い合わせ者';

    public function __construct(public Inquiry $inquiry) {}

    public static function texts(): array
    {
        return [
            'default' => ['label' => 'お問い合わせの受付', 'subject' => '【みなペイ Crypto】お問い合わせを受け付けました（受付番号 {受付番号}）',
                'intro' => ['みなペイ Crypto へお問い合わせいただき、ありがとうございます。次のとおり受け付けました。内容を確認し、担当者からメールでご連絡します。'],
                'outro' => ['お心当たりのない場合は、このメールを破棄してください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['お名前' => 'フォームに入力されたお名前', '受付番号' => '例：12'];
    }

    protected function vars(): array
    {
        return ['お名前' => $this->inquiry->name, '受付番号' => (string) $this->inquiry->id];
    }

    /** The language of the mail: Japanese for the Japanese pages, English for the others. */
    public static function localeFor(Inquiry $inquiry): string
    {
        return $inquiry->locale === 'ja' ? 'ja' : 'en';
    }

    protected function greeting(): string
    {
        return app()->getLocale() === 'en' ? 'Dear '.$this->inquiry->name.',' : $this->inquiry->name.' 様';
    }

    protected function rows(): array
    {
        $i = $this->inquiry;

        return [
            __('受付番号') => (string) $i->id,
            __('受付日時') => $i->created_at?->copy()->setTimezone('Asia/Tokyo')->format('Y-m-d H:i'),
            __('お問い合わせの種類') => __(Inquiry::KINDS[$i->kind] ?? $i->kind),
        ];
    }
}
