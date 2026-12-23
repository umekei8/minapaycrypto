<?php

namespace App\Mail;

use App\Models\BusinessCardOrder;
use App\Support\PaymentView;
use App\Support\Portal;

/** Business card order notices to the agent. Bank details stay in the portal (order page), not in the mail. */
class BusinessCardOrderMail extends SystemMail
{
    public const LABEL = '名刺の注文（受付・入金・発送・取消）';

    public const RECIPIENT = '代理店';

    public function __construct(public BusinessCardOrder $order, public string $kind) {}

    public static function texts(): array
    {
        return [
            'placed' => ['label' => '注文の受付', 'subject' => '【みなペイ Crypto】名刺のご注文を受け付けました（注文番号 {注文番号}）',
                'intro' => ['名刺のご注文を受け付けました。支払期限までにお振込みください。ご入金の確認後に制作します。'],
                'outro' => ['お振込先は、代理店管理画面の注文詳細でご確認ください。お振込名義の前に注文番号「{振込用注文番号}」を入れてください。']],
            'paid' => ['label' => '入金の確認', 'subject' => '【みなペイ Crypto】ご入金を確認しました（名刺 注文番号 {注文番号}）',
                'intro' => ['ご入金を確認しました。名刺の制作を進めます。発送しましたら、あらためてお知らせします。'], 'outro' => []],
            'shipped' => ['label' => '発送', 'subject' => '【みなペイ Crypto】名刺を発送しました（注文番号 {注文番号}）',
                'intro' => ['ご注文の名刺を発送しました。'], 'outro' => []],
            'canceled' => ['label' => 'キャンセル', 'subject' => '【みなペイ Crypto】名刺のご注文をキャンセルしました（注文番号 {注文番号}）',
                'intro' => ['下記のご注文をキャンセルしました。'], 'outro' => []],
        ];
    }

    public static function placeholders(): array
    {
        return ['代理店名' => '代理店の会社名', '注文番号' => '例：BC-0001', '振込用注文番号' => '注文番号からハイフンを除いたもの。例：BC0001',
            '数量' => '例：3'];
    }

    public function variant(): string
    {
        return $this->kind;
    }

    protected function vars(): array
    {
        $o = $this->order;

        return ['代理店名' => $o->agent->company, '注文番号' => $o->number, '振込用注文番号' => $o->transferRef(), '数量' => $o->quantity];
    }

    protected function greeting(): string
    {
        return $this->order->agent->company.' 御中';
    }

    protected function rows(): array
    {
        $o = $this->order;
        $rows = ['注文番号' => $o->number, '商品' => '名刺 × '.$o->quantity.'個', 'お名前（名刺）' => $o->card['name_ja'] ?? '',
            'ご請求金額（税込）' => PaymentView::yen($o->total_jpy)];

        return $rows + match ($this->kind) {
            'placed' => ['支払期限' => $o->due_on->format('Y-m-d')],
            'paid' => ['入金日' => $o->paid_on?->format('Y-m-d')],
            'shipped' => ['配送業者' => $o->carrier, '追跡番号' => $o->tracking_no ?: '—'],
            'canceled' => ['理由' => $o->cancel_reason ?: '—'],
        };
    }

    protected function button(): ?array
    {
        return [$this->kind === 'placed' ? 'お振込先・注文内容を確認する' : '注文を確認する', Portal::Agent->route('business-cards.show', $this->order)];
    }
}
