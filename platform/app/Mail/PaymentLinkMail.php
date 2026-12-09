<?php

namespace App\Mail;

use App\Models\PaymentLink;
use App\Support\PaymentView;

/** To the customer: the merchant asks for a payment (メールリンク決済). */
class PaymentLinkMail extends SystemMail
{
    public function __construct(public PaymentLink $link) {}

    protected function subjectLine(): string
    {
        return $this->link->merchant->store_name.' からのお支払いのお願い';
    }

    protected function greeting(): string
    {
        return 'お客様';
    }

    protected function intro(): array
    {
        $out = [$this->link->merchant->store_name.' から、お支払いのお願いが届いています。'];
        if ($this->link->message) {
            $out[] = '【'.$this->link->merchant->store_name.' からのメッセージ】';
            foreach (preg_split('/\R/u', trim($this->link->message)) as $line) {
                $out[] = $line;
            }
        }

        return $out;
    }

    protected function rows(): array
    {
        return ['内容' => $this->link->title, '金額' => PaymentView::yen($this->link->amount_jpy), '有効期限' => $this->link->expires_at->format('Y-m-d H:i')];
    }

    protected function button(): ?array
    {
        return ['お支払いはこちら', $this->link->url()];
    }

    protected function outro(): array
    {
        $coins = implode('・', $this->link->merchant->enabled_currencies ?? []);

        return [
            ($coins ? $coins.' でお支払いいただけます。' : '').'お心当たりのない場合は、このメールを破棄してください。',
            'ご注文の内容については、'.$this->link->merchant->store_name.' に直接お問い合わせください。',
        ];
    }
}
