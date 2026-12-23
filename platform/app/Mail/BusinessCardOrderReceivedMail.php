<?php

namespace App\Mail;

use App\Models\BusinessCardOrder;
use App\Support\PaymentView;
use App\Support\Portal;

/** A new business card order, to the operator's order address (config operator.business_card_order_email). */
class BusinessCardOrderReceivedMail extends SystemMail
{
    public const LABEL = '名刺の受注（運営への通知）';

    public const RECIPIENT = '運営';

    public function __construct(public BusinessCardOrder $order) {}

    public static function texts(): array
    {
        return [
            'default' => ['label' => '名刺の受注', 'subject' => '【みなペイ Crypto】名刺の受注（{注文番号}・{代理店名}）',
                'intro' => ['代理店から名刺の注文が入りました。ご入金の確認後に制作・発送してください。'],
                'outro' => ['入金確認・制作・発送の状態は、Admin 管理画面の「名刺の受注」で管理します。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['注文番号' => '例：BC-0001', '代理店名' => '代理店の会社名'];
    }

    protected function vars(): array
    {
        return ['注文番号' => $this->order->number, '代理店名' => $this->order->agent->company];
    }

    protected function greeting(): string
    {
        return 'ご担当者 様';
    }

    protected function rows(): array
    {
        $o = $this->order;
        $c = $o->card;
        $s = $o->ship_to;
        $rows = ['注文番号' => $o->number, '注文日時' => $o->created_at?->format('Y-m-d H:i'), '代理店' => $o->agent->code.' '.$o->agent->company,
            '数量' => $o->quantity.'個', '合計（税込）' => PaymentView::yen($o->total_jpy).'（うち送料 '.PaymentView::yen($o->shipping_jpy).'）',
            '支払期限' => $o->due_on->format('Y-m-d')];
        foreach (BusinessCardOrder::CARD_FIELDS as $k => $label) {
            $rows['名刺：'.$label] = $k === 'postal' ? '〒'.($c[$k] ?? '') : ($c[$k] ?? '');
        }

        return $rows + ['お届け先' => $s['name'].' 〒'.$s['postal'].' '.$s['address'].' TEL '.$s['phone']];
    }

    protected function button(): ?array
    {
        return ['受注を確認する', Portal::Admin->route('business-card-orders.show', $this->order)];
    }
}
