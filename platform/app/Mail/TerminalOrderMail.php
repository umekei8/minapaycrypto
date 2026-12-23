<?php

namespace App\Mail;

use App\Models\TerminalOrder;
use App\Support\PaymentView;
use App\Support\Portal;

/** Order notices to the agent. Bank details stay in the portal (invoice page), not in the mail. */
class TerminalOrderMail extends SystemMail
{
    public const LABEL = '決済端末の注文（受付・入金・発送・取消・お支払いのお知らせ）';

    public const RECIPIENT = '代理店';

    public function __construct(public TerminalOrder $order, public string $kind) {}

    public static function texts(): array
    {
        return [
            'placed' => ['label' => '注文の受付と請求書', 'subject' => '【みなペイ Crypto】ご注文の受付と請求書（注文番号 {注文番号}）',
                'intro' => ['決済端末のご注文を受け付け、請求書を発行しました。支払期限までにお振込みください。'],
                'outro' => ['お振込先は、代理店管理画面の請求書でご確認ください。お振込名義の前に注文番号「{振込用注文番号}」を入れてください。']],
            'paid' => ['label' => '入金の確認', 'subject' => '【みなペイ Crypto】ご入金を確認しました（注文番号 {注文番号}）',
                'intro' => ['ご入金を確認しました。端末の出荷準備を進めます。発送しましたら、あらためてお知らせします。'], 'outro' => []],
            'shipped' => ['label' => '発送', 'subject' => '【みなペイ Crypto】端末を発送しました（注文番号 {注文番号}）',
                'intro' => ['ご注文の端末を発送しました。到着しましたら、代理店管理画面で到着の確認をお願いします。'], 'outro' => []],
            'canceled' => ['label' => 'キャンセル', 'subject' => '【みなペイ Crypto】ご注文をキャンセルしました（注文番号 {注文番号}）',
                'intro' => ['下記のご注文をキャンセルしました。'], 'outro' => []],
            'due_soon' => ['label' => 'お支払い期限の前のお知らせ', 'subject' => '【みなペイ Crypto】お支払い期限が近づいています（端末 注文番号 {注文番号}）',
                'intro' => ['ご注文（端末）の代金のお支払い期限が近づいています。期限までにお振込みください。すでにお振込みいただいた場合は、行き違いですのでご容赦ください。'],
                'outro' => ['お振込先は、代理店管理画面の請求書でご確認ください。お振込名義の前に注文番号「{振込用注文番号}」を入れてください。']],
            'overdue' => ['label' => 'お支払い期限を過ぎたお知らせ', 'subject' => '【みなペイ Crypto】お支払い期限を過ぎています（端末 注文番号 {注文番号}）',
                'intro' => ['ご注文（端末）の代金のお支払い期限を過ぎましたが、ご入金を確認できていません。お早めにお振込みください。すでにお振込みいただいた場合は、行き違いですのでご容赦ください。'],
                'outro' => ['お振込先は、代理店管理画面の請求書でご確認ください。お振込名義の前に注文番号「{振込用注文番号}」を入れてください。']],
            'final' => ['label' => 'お支払いの再度のお願い', 'subject' => '【みなペイ Crypto】【再度のお願い】ご注文代金のお支払い（端末 注文番号 {注文番号}）',
                'intro' => ['お支払い期限から7日が過ぎましたが、ご注文（端末）の代金のご入金を確認できていません。至急お振込みください。ご注文を取りやめる場合は、代理店管理画面からキャンセルできます。'],
                'outro' => ['ご不明な点は運営までお問い合わせください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['代理店名' => '代理店の会社名', '注文番号' => '例：TO-2026-0001', '振込用注文番号' => '注文番号からハイフンを除いたもの。例：TO20260001',
            '台数' => '例：5'];
    }

    public function variant(): string
    {
        return $this->kind;
    }

    protected function vars(): array
    {
        $o = $this->order;

        return ['代理店名' => $o->agent->company, '注文番号' => $o->number, '振込用注文番号' => str_replace('-', '', $o->number), '台数' => $o->quantity];
    }

    protected function greeting(): string
    {
        return $this->order->agent->company.' 御中';
    }

    protected function rows(): array
    {
        $o = $this->order;
        $rows = ['注文番号' => $o->number, '台数' => $o->quantity.'台', 'ご請求金額（税込）' => PaymentView::yen($o->total_jpy)];

        return $rows + match ($this->kind) {
            'placed' => ['請求番号' => $o->invoiceNumber(), '支払期限' => $o->due_on->format('Y-m-d')],
            'paid' => ['入金日' => $o->paid_on?->format('Y-m-d')],
            'shipped' => ['配送業者' => $o->carrier, '追跡番号' => $o->tracking_no ?: '—'],
            'canceled' => ['理由' => $o->cancel_reason ?: '—'] + ($o->refund_status ? ['返金' => 'ご入金済みの '.PaymentView::yen((int) $o->refund_amount_jpy).' は、運営からお振込みで返金します。'] : []),
            'due_soon', 'overdue', 'final' => ['支払期限' => $o->due_on->format('Y-m-d')],
        };
    }

    protected function button(): ?array
    {
        return [in_array($this->kind, ['placed', 'due_soon', 'overdue', 'final'], true) ? '請求書を確認する' : '注文を確認する', Portal::Agent->route('orders.show', $this->order)];
    }
}
