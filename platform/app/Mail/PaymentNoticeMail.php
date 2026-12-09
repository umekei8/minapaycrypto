<?php

namespace App\Mail;

use App\Models\Payment;
use App\Support\PaymentView;
use App\Support\Portal;

/** To the merchant: a payment was received (detected) or completed. No addresses in the mail. */
class PaymentNoticeMail extends SystemMail
{
    public function __construct(public Payment $payment, public string $kind) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】'.($this->kind === 'detected' ? '送金を受け付けました' : '決済が完了しました')
            .'（'.PaymentView::yen($this->payment->total_jpy).'・'.$this->payment->public_id.'）';
    }

    protected function greeting(): string
    {
        return $this->payment->merchant->store_name.' 御中';
    }

    protected function intro(): array
    {
        return [$this->kind === 'detected'
            ? 'お客様からの送金を検知しました。ブロックチェーンの承認が進むと完了します。'
            : 'ブロックチェーンの承認が完了し、決済が確定しました。'];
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

    protected function outro(): array
    {
        return ['通知の送信先と、通知するイベントは加盟店管理画面の「設定」で変更できます。'];
    }
}
