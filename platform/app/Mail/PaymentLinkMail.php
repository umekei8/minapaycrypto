<?php

namespace App\Mail;

use App\Models\PaymentLink;
use App\Support\PaymentView;

/** To the customer: the merchant asks for a payment (メールリンク決済). */
class PaymentLinkMail extends SystemMail
{
    public const LABEL = '加盟店からのお支払いのお願い（メールリンク決済）';

    public const RECIPIENT = 'お客様';

    public function __construct(public PaymentLink $link) {}

    /**
     * The opening stays in code (not editable): it is followed by the merchant's own message,
     * one paragraph per line, which a single placeholder could not reproduce.
     */
    public static function texts(): array
    {
        return [
            'default' => ['label' => 'お支払いのお願い', 'subject' => '{店舗名} からのお支払いのお願い',
                'outro' => ['{支払通貨の案内}お心当たりのない場合は、このメールを破棄してください。',
                    'ご注文の内容については、{店舗名} に直接お問い合わせください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['店舗名' => '請求元の店舗名', '内容' => 'お支払いの内容', '金額' => '例：¥5,500', '有効期限' => '例：2026-12-31 23:59',
            '支払通貨の案内' => '例：USDC・JPYC でお支払いいただけます。（使える通貨がなければ空）'];
    }

    protected function vars(): array
    {
        $l = $this->link;
        $coins = implode('・', $l->merchant->enabled_currencies ?? []);

        return ['店舗名' => $l->merchant->store_name, '内容' => $l->title, '金額' => PaymentView::yen($l->amount_jpy),
            '有効期限' => $l->expires_at?->format('Y-m-d H:i'), '支払通貨の案内' => $coins ? $coins.' でお支払いいただけます。' : ''];
    }

    protected function greeting(): string
    {
        return 'お客様';
    }

    protected function intro(): array
    {
        $out = [$this->link->merchant->store_name.' から、お支払いのお願いが届いています。'];
        if ($this->link->message) {
            $out[] = '【'.$this->link->merchant->store_name.' からのメッセージ】';
            foreach (preg_split('/\R/u', trim($this->link->message)) as $line) {
                $out[] = $line;
            }
        }

        return $out;
    }

    protected function rows(): array
    {
        return ['内容' => $this->link->title, '金額' => PaymentView::yen($this->link->amount_jpy), '有効期限' => $this->link->expires_at->format('Y-m-d H:i')];
    }

    protected function button(): ?array
    {
        return ['お支払いはこちら', $this->link->url()];
    }
}
