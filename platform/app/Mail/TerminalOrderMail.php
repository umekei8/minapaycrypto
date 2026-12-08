<?php

namespace App\Mail;

use App\Models\TerminalOrder;
use App\Support\PaymentView;
use App\Support\Portal;

/** Order notices to the agent. Bank details stay in the portal (invoice page), not in the mail. */
class TerminalOrderMail extends SystemMail
{
    private const SUBJECTS = ['placed' => 'ご注文の受付と請求書', 'paid' => 'ご入金を確認しました', 'shipped' => '端末を発送しました',
        'canceled' => 'ご注文をキャンセルしました'];

    public function __construct(public TerminalOrder $order, public string $kind) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】'.self::SUBJECTS[$this->kind].'（注文番号 '.$this->order->number.'）';
    }

    protected function greeting(): string
    {
        return $this->order->agent->company.' 御中';
    }

    protected function intro(): array
    {
        return match ($this->kind) {
            'placed' => ['決済端末のご注文を受け付け、請求書を発行しました。支払期限までにお振込みください。'],
            'paid' => ['ご入金を確認しました。端末の出荷準備を進めます。発送しましたら、あらためてお知らせします。'],
            'shipped' => ['ご注文の端末を発送しました。到着しましたら、代理店管理画面で到着の確認をお願いします。'],
            'canceled' => ['下記のご注文をキャンセルしました。'],
        };
    }

    protected function rows(): array
    {
        $o = $this->order;
        $rows = ['注文番号' => $o->number, '台数' => $o->quantity.'台', 'ご請求金額（税込）' => PaymentView::yen($o->total_jpy)];

        return $rows + match ($this->kind) {
            'placed' => ['請求番号' => $o->invoiceNumber(), '支払期限' => $o->due_on->format('Y-m-d')],
            'paid' => ['入金日' => $o->paid_on?->format('Y-m-d')],
            'shipped' => ['配送業者' => $o->carrier, '追跡番号' => $o->tracking_no ?: '—'],
            'canceled' => ['理由' => $o->cancel_reason ?: '—'],
        };
    }

    protected function button(): ?array
    {
        return [$this->kind === 'placed' ? '請求書を確認する' : '注文を確認する', Portal::Agent->route('orders.show', $this->order)];
    }

    protected function outro(): array
    {
        return $this->kind === 'placed' ? ['お振込先は、代理店管理画面の請求書でご確認ください。お振込名義の前に注文番号「'.str_replace('-', '', $this->order->number).'」を入れてください。'] : [];
    }
}
