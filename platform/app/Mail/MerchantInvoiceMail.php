<?php

namespace App\Mail;

use App\Models\MerchantInvoice;
use App\Support\PaymentView;

/** To the customer: an invoice from the merchant (請求書決済). */
class MerchantInvoiceMail extends SystemMail
{
    public function __construct(public MerchantInvoice $invoice) {}

    protected function subjectLine(): string
    {
        return $this->invoice->merchant->store_name.' からの請求書（'.$this->invoice->number.'）';
    }

    protected function greeting(): string
    {
        return $this->invoice->addressee();
    }

    protected function intro(): array
    {
        return [$this->invoice->merchant->store_name.' から請求書が届いています。下のボタンから請求書の確認とお支払いができます。'];
    }

    protected function rows(): array
    {
        $i = $this->invoice;

        return ['請求番号' => $i->number, '件名' => $i->title, 'ご請求金額（税込）' => PaymentView::yen($i->total_jpy), 'お支払期限' => $i->due_on->format('Y-m-d')];
    }

    protected function button(): ?array
    {
        return ['請求書を確認して支払う', $this->invoice->url()];
    }

    protected function outro(): array
    {
        $coins = implode('・', $this->invoice->merchant->enabled_currencies ?? []);

        return [
            ($coins ? '暗号資産（'.$coins.'）でお支払いいただけます。' : '').'お心当たりのない場合は、このメールを破棄してください。',
            '請求の内容については、'.$this->invoice->merchant->store_name.' に直接お問い合わせください。',
        ];
    }
}
