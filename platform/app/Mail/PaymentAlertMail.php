<?php

namespace App\Mail;

use App\Models\PaymentAlert;
use App\Support\Portal;

class PaymentAlertMail extends SystemMail
{
    public const LABEL = '確認が必要な決済（アラート）';

    public const RECIPIENT = '加盟店';

    public function __construct(public PaymentAlert $alert) {}

    public static function texts(): array
    {
        $subject = '【みなペイ Crypto】確認が必要な決済があります（{種類}）';
        $intro = ['次の決済について、確認が必要です。'];
        $refund = ['必要に応じてお客様に返金し、加盟店管理画面の返金管理に記録してください。'];

        return [
            'underpaid' => ['label' => '不足入金', 'subject' => $subject, 'intro' => $intro,
                'outro' => ['不足分は、お客様に追加で送金していただくか、受け取った分の返金をご検討ください。']],
            'overpaid' => ['label' => '過剰入金', 'subject' => $subject, 'intro' => $intro, 'outro' => $refund],
            'late_payment' => ['label' => '期限後入金', 'subject' => $subject, 'intro' => $intro, 'outro' => $refund],
            'other' => ['label' => '承認遅延・その他', 'subject' => $subject, 'intro' => $intro,
                'outro' => ['ブロックチェーンの混雑などで承認に時間がかかっています。多くの場合、時間がたてば完了します。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['店舗名' => '加盟店の店舗名', '種類' => '例：不足入金', '決済ID' => '例：pay_xxxx'];
    }

    public function variant(): string
    {
        return in_array($this->alert->type, ['underpaid', 'overpaid', 'late_payment'], true) ? $this->alert->type : 'other';
    }

    protected function vars(): array
    {
        return ['店舗名' => $this->alert->merchant->store_name, '種類' => $this->alert->label(), '決済ID' => $this->alert->payment?->public_id];
    }

    protected function greeting(): string
    {
        return $this->alert->merchant->store_name.' 御中';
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
}
