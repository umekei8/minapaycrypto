<?php

namespace App\Mail;

use App\Models\Refund;
use App\Support\PaymentView;

/** To the customer when the merchant records a finished refund and asks for the notice (no addresses). */
class RefundNoticeMail extends SystemMail
{
    public function __construct(public Refund $refund) {}

    protected function subjectLine(): string
    {
        return '【'.$this->refund->merchant->store_name.'】返金のお知らせ';
    }

    protected function greeting(): string
    {
        return 'お客様';
    }

    protected function intro(): array
    {
        return [$this->refund->merchant->store_name.' から、次のお支払いの返金を行ったとのご連絡がありました。'];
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

    protected function outro(): array
    {
        return ['返金の内容・着金については、'.$this->refund->merchant->store_name.' に直接お問い合わせください。'];
    }
}
