<?php

namespace App\Mail;

use App\Models\TerminalShipment;
use App\Support\Portal;

/** request/canceled go to the agent, shipped goes to the merchant. */
class TerminalShipmentMail extends SystemMail
{
    public const LABEL = '決済端末の出荷指示・発送';

    public const RECIPIENT = '代理店';

    public function __construct(public TerminalShipment $shipment, public string $kind) {}

    public static function texts(): array
    {
        return [
            'request' => ['label' => '出荷のお願い（代理店へ）', 'subject' => '【みなペイ Crypto】出荷のお願い：{店舗名}（期限 {出荷期限}）',
                'intro' => ['ご紹介の加盟店の審査が完了しました。保有端末から出荷をお願いします。発送後、代理店管理画面で出荷登録（送り状番号）をしてください。'], 'outro' => []],
            'shipped' => ['label' => '発送のお知らせ（加盟店へ）', 'subject' => '【みなペイ Crypto】決済端末を発送しました',
                'intro' => ['決済端末を発送しました。届きましたら、加盟店管理画面の「端末管理」でアクティベートキーを発行し、端末に入力してください。'], 'outro' => []],
            'canceled' => ['label' => '出荷指示の取消（代理店へ）', 'subject' => '【みなペイ Crypto】出荷指示の取消：{店舗名}（{指示番号}）',
                'intro' => ['下記の出荷指示を取り消しました。出荷の必要はありません。'], 'outro' => []],
        ];
    }

    public static function placeholders(): array
    {
        return ['店舗名' => '出荷先の加盟店の店舗名', '指示番号' => '出荷指示の番号', '出荷期限' => '例：12/5', '台数' => '例：1'];
    }

    public function variant(): string
    {
        return $this->kind;
    }

    protected function vars(): array
    {
        $s = $this->shipment;

        return ['店舗名' => $s->merchant->store_name, '指示番号' => $s->number, '出荷期限' => $s->due_on?->format('n/j'), '台数' => $s->quantity];
    }

    protected function greeting(): string
    {
        return $this->kind === 'shipped' ? $this->shipment->merchant->company.' 御中' : $this->shipment->agent->company.' 御中';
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
