<?php

namespace App\Mail;

use App\Models\BusinessCardOrder;
use App\Models\TerminalOrder;
use App\Support\PaymentView;
use App\Support\Portal;

/** A paid order was canceled: tells the operator to refund the agent (Billing\OrderRefunds). */
class OrderRefundMail extends SystemMail
{
    public const LABEL = '入金済み注文のキャンセル（返金の依頼・運営への通知）';

    public const RECIPIENT = '運営';

    public function __construct(public TerminalOrder|BusinessCardOrder $order) {}

    public static function texts(): array
    {
        $outro = ['代理店に返金したら、Admin 管理画面の注文詳細で「返金済にする」を押して返金日を記録してください。記録するまで、注文は「要返金」と表示されます。'];

        return [
            'terminal' => ['label' => '端末の注文', 'subject' => '【みなペイ Crypto】要返金：端末の注文 {注文番号} がキャンセルされました（{代理店名}）',
                'intro' => ['入金済みの端末の注文がキャンセルされました。代理店へ {返金額} の返金をお手続きください。'], 'outro' => $outro],
            'card' => ['label' => '名刺の注文', 'subject' => '【みなペイ Crypto】要返金：名刺の注文 {注文番号} がキャンセルされました（{代理店名}）',
                'intro' => ['入金済みの名刺の注文がキャンセルされました。代理店へ {返金額} の返金をお手続きください。'], 'outro' => $outro],
        ];
    }

    public static function placeholders(): array
    {
        return ['注文番号' => '例：O-0001、BC-0001', '代理店名' => '代理店の会社名', '返金額' => '例：¥4,880'];
    }

    public function variant(): string
    {
        return $this->order instanceof BusinessCardOrder ? 'card' : 'terminal';
    }

    protected function vars(): array
    {
        return ['注文番号' => $this->order->number, '代理店名' => $this->order->agent->company, '返金額' => PaymentView::yen((int) $this->order->refund_amount_jpy)];
    }

    protected function greeting(): string
    {
        return 'ご担当者 様';
    }

    protected function rows(): array
    {
        $o = $this->order;

        return ['注文番号' => $o->number, '代理店' => $o->agent->code.' '.$o->agent->company, '入金日' => $o->paid_on?->format('Y-m-d'),
            '返金額' => PaymentView::yen((int) $o->refund_amount_jpy), 'キャンセル日時' => $o->canceled_at?->format('Y-m-d H:i'), '理由' => $o->cancel_reason ?: '—'];
    }

    protected function button(): ?array
    {
        return ['注文を確認する', $this->order instanceof BusinessCardOrder
            ? Portal::Admin->route('business-card-orders.show', $this->order) : Portal::Admin->route('terminal-orders.show', $this->order)];
    }
}
