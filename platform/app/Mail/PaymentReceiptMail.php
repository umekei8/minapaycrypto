<?php

namespace App\Mail;

use App\Models\Payment;
use App\Support\PaymentView;

/** To the customer when the payment is complete. */
class PaymentReceiptMail extends SystemMail
{
    public function __construct(public Payment $payment) {}

    protected function subjectLine(): string
    {
        return '【'.$this->payment->merchant->store_name.'】お支払いが完了しました';
    }

    protected function greeting(): string
    {
        return 'お客様';
    }

    protected function intro(): array
    {
        return ['お支払いを確認しました。ありがとうございました。'];
    }

    protected function rows(): array
    {
        $p = $this->payment;

        return array_filter([
            'お支払い先' => $p->merchant->store_name,
            '内容' => $p->description,
            '金額' => PaymentView::yen($p->total_jpy),
            'お支払い数量' => PaymentView::amount($p->received_amount, $p->currency).' '.$p->currency,
            '決済ID' => $p->public_id,
            '完了日時' => $p->confirmed_at?->copy()->setTimezone('Asia/Tokyo')->format('Y-m-d H:i'),
        ], fn ($v) => $v !== null && $v !== '');
    }

    protected function button(): ?array
    {
        return ['お支払い内容を表示', route('pay.show', $this->payment)];
    }

    protected function outro(): array
    {
        return ['ご注文の内容については、'.$this->payment->merchant->store_name.' に直接お問い合わせください。'];
    }
}
