<?php

namespace App\Mail;

use App\Models\Payment;
use App\Support\PaymentView;
use App\Support\Portal;

/** To the merchant: a payment was received (detected) or completed. No addresses in the mail. */
class PaymentNoticeMail extends SystemMail
{
    public const LABEL = '決済の通知（送金検知・完了）';

    public const RECIPIENT = '加盟店';

    public function __construct(public Payment $payment, public string $kind) {}

    public static function texts(): array
    {
        $outro = ['通知の送信先と、通知するイベントは加盟店管理画面の「設定」で変更できます。'];

        return [
            'detected' => ['label' => '送金を検知', 'subject' => '【みなペイ Crypto】送金を受け付けました（{請求額}・{決済ID}）',
                'intro' => ['お客様からの送金を検知しました。ブロックチェーンの承認が進むと完了します。'], 'outro' => $outro],
            'confirmed' => ['label' => '決済が完了', 'subject' => '【みなペイ Crypto】決済が完了しました（{請求額}・{決済ID}）',
                'intro' => ['ブロックチェーンの承認が完了し、決済が確定しました。'], 'outro' => $outro],
        ];
    }

    public static function placeholders(): array
    {
        return ['店舗名' => '加盟店の店舗名', '請求額' => '例：¥1,100', '決済ID' => '例：pay_xxxx'];
    }

    public function variant(): string
    {
        return $this->kind === 'detected' ? 'detected' : 'confirmed';
    }

    protected function vars(): array
    {
        return ['店舗名' => $this->payment->merchant->store_name, '請求額' => PaymentView::yen($this->payment->total_jpy), '決済ID' => $this->payment->public_id];
    }

    protected function greeting(): string
    {
        return $this->payment->merchant->store_name.' 御中';
    }

    protected function rows(): array
    {
        $p = $this->payment;

        return ['決済ID' => $p->public_id, 'チャネル' => PaymentView::CHANNEL[$p->channel] ?? $p->channel, '請求額' => PaymentView::yen($p->total_jpy),
            '受取数量' => PaymentView::amount($p->received_amount, $p->currency).' '.$p->currency]
            + ($p->order_id ? ['注文番号' => $p->order_id] : [])
            + [($this->kind === 'detected' ? '検知日時' : '完了日時') => ($this->kind === 'detected' ? $p->detected_at : $p->confirmed_at)?->format('Y-m-d H:i')];
    }

    protected function button(): ?array
    {
        return ['取引を確認する', Portal::Merchant->route('payments.show', $this->payment)];
    }
}
