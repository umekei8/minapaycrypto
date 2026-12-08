<?php

namespace App\Mail;

use App\Models\TerminalShipment;
use App\Support\Portal;

/** request/canceled go to the agent, shipped goes to the merchant. */
class TerminalShipmentMail extends SystemMail
{
    public function __construct(public TerminalShipment $shipment, public string $kind) {}

    protected function subjectLine(): string
    {
        $s = $this->shipment;

        return '【みなペイ Crypto】'.match ($this->kind) {
            'request' => "出荷のお願い：{$s->merchant->store_name}（期限 {$s->due_on->format('n/j')}）",
            'shipped' => '決済端末を発送しました',
            'canceled' => "出荷指示の取消：{$s->merchant->store_name}（{$s->number}）",
        };
    }

    protected function greeting(): string
    {
        return $this->kind === 'shipped' ? $this->shipment->merchant->company.' 御中' : $this->shipment->agent->company.' 御中';
    }

    protected function intro(): array
    {
        return match ($this->kind) {
            'request' => ['ご紹介の加盟店の審査が完了しました。保有端末から出荷をお願いします。発送後、代理店管理画面で出荷登録（送り状番号）をしてください。'],
            'shipped' => ['決済端末を発送しました。届きましたら、加盟店管理画面の「端末管理」でアクティベートキーを発行し、端末に入力してください。'],
            'canceled' => ['下記の出荷指示を取り消しました。出荷の必要はありません。'],
        };
    }

    protected function rows(): array
    {
        $s = $this->shipment;

        return match ($this->kind) {
            'request' => ['指示番号' => $s->number, '出荷先' => $s->merchant->store_name.'（'.$s->merchant->code.'）', '台数' => $s->quantity.'台', '出荷期限' => $s->due_on->format('Y-m-d')],
            'shipped' => ['台数' => $s->quantity.'台', '配送業者' => $s->carrier, '追跡番号' => $s->tracking_no ?: '—', '発送日' => $s->shipped_on->format('Y-m-d')],
            'canceled' => ['指示番号' => $s->number, '理由' => $s->cancel_reason],
        };
    }

    protected function button(): ?array
    {
        return match ($this->kind) {
            'request' => ['出荷登録をする', Portal::Agent->route('shipments.show', $this->shipment)],
            'shipped' => ['端末管理を開く', Portal::Merchant->route('terminals.index')],
            'canceled' => null,
        };
    }
}
