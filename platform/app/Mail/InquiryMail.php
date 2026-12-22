<?php

namespace App\Mail;

use App\Models\Inquiry;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Envelope;

/** A contact-form inquiry from the corporate site, sent to the operator's support address. Reply goes to the sender. */
class InquiryMail extends SystemMail
{
    public const LABEL = 'Webサイトからのお問い合わせ';

    public const RECIPIENT = '運営';

    public function __construct(public Inquiry $inquiry) {}

    public static function texts(): array
    {
        return [
            'default' => ['label' => 'Webサイトからのお問い合わせ', 'subject' => '【みなペイ Crypto】Webサイトからのお問い合わせ（{種別}）{会社名}',
                'intro' => ['Webサイトのお問い合わせフォームから、次の内容が届きました。このメールに返信すると、お問い合わせいただいた方へ返信できます。'],
                'outro' => ['お問い合わせは、Admin 管理画面の「お問い合わせ」でも確認できます。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['種別' => '加盟店として導入したい／代理店になりたい／その他', '会社名' => '会社・店舗名（未入力のときはお名前）'];
    }

    protected function vars(): array
    {
        return ['種別' => $this->inquiry->kindLabel(), '会社名' => $this->inquiry->company ?: $this->inquiry->name];
    }

    public function envelope(): Envelope
    {
        return parent::envelope()->replyTo(new Address($this->inquiry->email, $this->inquiry->name));
    }

    protected function greeting(): string
    {
        return 'ご担当者 様';
    }

    protected function rows(): array
    {
        $i = $this->inquiry;

        return array_filter([
            '受付番号' => (string) $i->id, '受付日時' => $i->created_at?->format('Y-m-d H:i'), '種別' => $i->kindLabel(),
            '会社・店舗名' => $i->company, 'お名前' => $i->name, 'メールアドレス' => $i->email, '電話番号' => $i->phone,
            'お問い合わせ内容' => $i->message, 'ページの言語' => Inquiry::LOCALES[$i->locale] ?? $i->locale, '送信元のページ' => $i->page,
        ], fn ($v) => $v !== null && $v !== '');
    }
}
