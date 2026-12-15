<?php

namespace App\Mail;

use App\Models\Payment;
use App\Support\PaymentView;

/** To the customer when the payment is complete. */
class PaymentReceiptMail extends SystemMail
{
    public const LABEL = 'お支払い完了（領収）';

    public const RECIPIENT = 'お客様';

    public function __construct(public Payment $payment) {}

    public static function texts(): array
    {
        return [
            'default' => ['label' => 'お支払い完了', 'subject' => '【{店舗名}】お支払いが完了しました',
                'intro' => ['お支払いを確認しました。ありがとうございました。'],
                'outro' => ['ご注文の内容については、{店舗名} に直接お問い合わせください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['店舗名' => 'お支払い先の店舗名', '金額' => '例：¥1,100', '決済ID' => '例：pay_xxxx'];
    }

    protected function vars(): array
    {
        return ['店舗名' => $this->payment->merchant->store_name, '金額' => PaymentView::yen($this->payment->total_jpy), '決済ID' => $this->payment->public_id];
    }

    protected function greeting(): string
    {
        return __('お客様');
    }

    protected function rows(): array
    {
        $p = $this->payment;

        return array_filter([
            __('お支払い先') => $p->merchant->store_name,
            __('内容') => $p->description,
            __('金額') => PaymentView::yen($p->total_jpy),
            __('お支払い数量') => PaymentView::amount($p->received_amount, $p->currency).' '.$p->currency,
            __('決済ID') => $p->public_id,
            __('完了日時') => $p->confirmed_at?->copy()->setTimezone('Asia/Tokyo')->format('Y-m-d H:i'),
        ], fn ($v) => $v !== null && $v !== '');
    }

    protected function button(): ?array
    {
        return [__('お支払い内容を表示'), route('pay.show', $this->payment)];
    }
}
