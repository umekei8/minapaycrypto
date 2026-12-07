<?php

namespace App\Mail;

use App\Models\PaymentAlert;
use App\Support\Portal;

class PaymentAlertMail extends SystemMail
{
    public function __construct(public PaymentAlert $alert) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】確認が必要な決済があります（'.$this->alert->label().'）';
    }

    protected function greeting(): string
    {
        return $this->alert->merchant->store_name.' 御中';
    }

    protected function intro(): array
    {
        return ['次の決済について、確認が必要です。'];
    }

    protected function rows(): array
    {
        return ['種類' => $this->alert->label(), '決済ID' => $this->alert->payment->public_id, '内容' => $this->alert->message,
            '発生日時' => $this->alert->raised_at->format('Y-m-d H:i')];
    }

    protected function button(): ?array
    {
        return ['取引を確認する', Portal::Merchant->route('payments.show', $this->alert->payment)];
    }

    protected function outro(): array
    {
        return match ($this->alert->type) {
            'underpaid' => ['不足分は、お客様に追加で送金していただくか、受け取った分の返金をご検討ください。'],
            'overpaid', 'late_payment' => ['必要に応じてお客様に返金し、加盟店管理画面の返金管理に記録してください。'],
            default => ['ブロックチェーンの混雑などで承認に時間がかかっています。多くの場合、時間がたてば完了します。'],
        };
    }
}
