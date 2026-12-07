<?php

namespace App\Mail;

use App\Models\FeeInvoice;
use App\Models\MonthClose;
use App\Support\PaymentView;
use App\Support\Portal;

/** Fee invoice notice. The bank account is shown only in the portal, not in the mail. */
class FeeInvoiceMail extends SystemMail
{
    public function __construct(public FeeInvoice $invoice) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】'.MonthClose::label($this->invoice->period).'分 プラットフォーム利用料のご請求（'.$this->invoice->number.'）';
    }

    protected function greeting(): string
    {
        return $this->invoice->merchant->company.' 御中';
    }

    protected function intro(): array
    {
        return [MonthClose::label($this->invoice->period).'分のプラットフォーム利用料の請求書を発行しました。'];
    }

    protected function rows(): array
    {
        return ['請求番号' => $this->invoice->number, '加盟店コード' => $this->invoice->merchant->code,
            'ご請求金額（税込）' => PaymentView::yen($this->invoice->total_jpy), '支払期限' => $this->invoice->due_on->format('Y-m-d')];
    }

    protected function button(): ?array
    {
        return ['請求書を確認する', Portal::Merchant->route('fee-invoices.show', $this->invoice)];
    }

    protected function outro(): array
    {
        return ['お振込先と明細は、加盟店管理画面の請求書でご確認ください。'];
    }
}
