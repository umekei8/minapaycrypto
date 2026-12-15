<?php

namespace App\Mail;

use App\Models\Refund;
use App\Support\PaymentView;

/** To the customer when the merchant records a finished refund and asks for the notice (no addresses). */
class RefundNoticeMail extends SystemMail
{
    public const LABEL = '返金のお知らせ';

    public const RECIPIENT = 'お客様';

    public function __construct(public Refund $refund) {}

    public static function texts(): array
    {
        return [
            'default' => ['label' => '返金のお知らせ', 'subject' => '【{店舗名}】返金のお知らせ',
                'intro' => ['{店舗名} から、次のお支払いの返金を行ったとのご連絡がありました。'],
                'outro' => ['返金の内容・着金については、{店舗名} に直接お問い合わせください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['店舗名' => '返金元の店舗名', '返金額' => '例：¥1,100'];
    }

    protected function vars(): array
    {
        return ['店舗名' => $this->refund->merchant->store_name, '返金額' => PaymentView::yen($this->refund->amount_jpy)];
    }

    protected function greeting(): string
    {
        return 'お客様';
    }

    protected function rows(): array
    {
        $r = $this->refund;
        $p = $r->payment;

        return array_filter([
            '返金元' => $r->merchant->store_name,
            '元のお支払い' => trim(($p->description ?? '').' '.PaymentView::yen($p->total_jpy)),
            '返金額' => PaymentView::yen($r->amount_jpy),
            '返金数量' => $r->isCrypto() && $r->crypto_amount !== null ? PaymentView::amount($r->crypto_amount, $r->currency).' '.$r->currency : null,
            '返金方法' => Refund::METHODS[$r->method] ?? null,
            '返金日' => $r->refunded_at?->format('Y-m-d'),
            '決済ID' => $p->public_id,
        ], fn ($v) => $v !== null && $v !== '');
    }
}
