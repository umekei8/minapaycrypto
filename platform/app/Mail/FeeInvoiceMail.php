<?php

namespace App\Mail;

use App\Models\FeeInvoice;
use App\Models\MonthClose;
use App\Support\PaymentView;
use App\Support\Portal;

/**
 * Fee invoice notice, and the payment reminders (kind: due_soon, overdue, final; see Services\Billing\Dunning).
 * The bank account is shown only in the portal, not in the mail.
 */
class FeeInvoiceMail extends SystemMail
{
    public function __construct(public FeeInvoice $invoice, public string $kind = 'issued') {}

    protected function subjectLine(): string
    {
        $month = MonthClose::label($this->invoice->period);

        return '【みなペイ Crypto】'.match ($this->kind) {
            'due_soon' => $month.'分 プラットフォーム利用料のお支払期限が近づいています',
            'overdue' => 'お支払期限を過ぎています（'.$month.'分 プラットフォーム利用料）',
            'final' => '【再送】お支払いのお願い（'.$month.'分 プラットフォーム利用料）',
            default => $month.'分 プラットフォーム利用料のご請求',
        }.'（'.$this->invoice->number.'）';
    }

    protected function greeting(): string
    {
        return $this->invoice->merchant->company.' 御中';
    }

    protected function intro(): array
    {
        $month = MonthClose::label($this->invoice->period);

        return match ($this->kind) {
            'due_soon' => [$month.'分のプラットフォーム利用料のお支払期限が近づいています。お支払いがまだの場合は、期限までにお振込みください。'],
            'overdue' => ['下記のご請求について、お支払期限までにご入金を確認できておりません。お手数ですが、お振込みをお願いいたします。'],
            'final' => ['下記のご請求について、お支払期限を過ぎてもご入金を確認できておりません。至急お振込みをお願いいたします。',
                'お支払いの確認ができない状態が続く場合、サービスのご利用を停止させていただくことがあります。'],
            default => [$month.'分のプラットフォーム利用料の請求書を発行しました。'],
        };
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
        return array_merge(['お振込先と明細は、加盟店管理画面の請求書でご確認ください。'],
            $this->kind === 'issued' ? [] : ['行き違いでお支払い済みの場合は、ご容赦ください。']);
    }
}
