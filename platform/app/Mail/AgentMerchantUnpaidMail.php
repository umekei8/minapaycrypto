<?php

namespace App\Mail;

use App\Models\FeeInvoice;
use App\Models\MonthClose;
use App\Support\PaymentView;

/**
 * Tells the referring agent that a merchant it referred has not paid a fee invoice, so that the agent presses the
 * merchant for payment (owner, 2026-12-30), and when the merchant is suspended or terminated for it
 * (Services\Billing\Nonpayment). Only the invoice number, month, amount and due date are given: no bank details.
 */
class AgentMerchantUnpaidMail extends SystemMail
{
    public const LABEL = '紹介加盟店の利用料未納（督促のお願い）';

    public const RECIPIENT = '代理店';

    public function __construct(public FeeInvoice $invoice, public string $kind = 'overdue') {}

    public static function texts(): array
    {
        $rule = '利用料の未納が、お支払期限から2か月続いた場合はサービスの利用を停止し、3か月続いた場合は強制解約となります。';
        $outro = ['行き違いでお支払い済みの場合は、ご容赦ください。ご不明な点は、{問い合わせ先} までお問い合わせください。'];

        return [
            'overdue' => ['label' => '督促のお願い', 'subject' => '【みなペイ Crypto】紹介加盟店の利用料が未納です（{加盟店名}）',
                'intro' => ['ご紹介いただいた加盟店の下記のご請求について、お支払期限を過ぎてもご入金を確認できておりません。', 'お手数ですが、加盟店へお支払いの督促をお願いいたします。', $rule],
                'outro' => $outro],
            'suspended' => ['label' => '利用停止', 'subject' => '【みなペイ Crypto】紹介加盟店のご利用を停止しました（{加盟店名}）',
                'intro' => ['ご紹介いただいた加盟店の利用料の未納が、お支払期限から2か月続いたため、サービスの利用を停止しました。', 'お支払いを確認できれば利用を再開します。引き続き、加盟店へお支払いの督促をお願いいたします。'],
                'outro' => $outro],
            'terminated' => ['label' => '強制解約', 'subject' => '【みなペイ Crypto】紹介加盟店の契約を解約しました（{加盟店名}）',
                'intro' => ['ご紹介いただいた加盟店の利用料の未納が、お支払期限から3か月続いたため、加盟店契約を解約しました。', 'この加盟店の決済はなくなるため、継続報酬も発生しなくなります。'],
                'outro' => $outro],
        ];
    }

    public static function placeholders(): array
    {
        return ['代理店名' => '代理店の会社名', '加盟店名' => '加盟店の店舗名', '加盟店コード' => '例：M-0001', '対象月' => '例：2026年11月',
            '請求番号' => '例：FI-2026-11-0001', '支払期限' => '例：2026-12-31', '問い合わせ先' => '運営のサポート用メールアドレス'];
    }

    public function variant(): string
    {
        return in_array($this->kind, ['suspended', 'terminated'], true) ? $this->kind : 'overdue';
    }

    protected function vars(): array
    {
        $i = $this->invoice;

        return ['代理店名' => $i->merchant->agent?->company, '加盟店名' => $i->merchant->store_name, '加盟店コード' => $i->merchant->code,
            '対象月' => MonthClose::label($i->period), '請求番号' => $i->number, '支払期限' => $i->due_on?->format('Y-m-d'),
            '問い合わせ先' => config('operator.support_email')];
    }

    protected function greeting(): string
    {
        return ($this->invoice->merchant->agent?->company ?? '').' 御中';
    }

    protected function rows(): array
    {
        $i = $this->invoice;

        return ['加盟店' => $i->merchant->code.' '.$i->merchant->store_name, '対象月' => MonthClose::label($i->period), '請求番号' => $i->number,
            'ご請求金額（税込）' => PaymentView::yen($i->total_jpy), '支払期限' => $i->due_on->format('Y-m-d')];
    }

    protected function button(): ?array
    {
        return null;
    }
}
