<?php

namespace App\Mail;

use App\Models\MerchantInvoice;
use App\Support\PaymentView;

/** To the customer: an invoice from the merchant (請求書決済). */
class MerchantInvoiceMail extends SystemMail
{
    public const LABEL = '加盟店からの請求書（請求書決済）';

    public const RECIPIENT = 'お客様';

    public function __construct(public MerchantInvoice $invoice) {}

    public static function texts(): array
    {
        return [
            'default' => ['label' => '請求書の送付', 'subject' => '{店舗名} からの請求書（{請求番号}）',
                'intro' => ['{店舗名} から請求書が届いています。下のボタンから請求書の確認とお支払いができます。'],
                'outro' => ['{支払通貨の案内}お心当たりのない場合は、このメールを破棄してください。',
                    '請求の内容については、{店舗名} に直接お問い合わせください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['店舗名' => '請求元の店舗名', '請求番号' => '例：MP-INV-0001', '件名' => '請求書の件名', '請求額' => '例：¥11,000', '支払期限' => '例：2026-12-31',
            '支払通貨の案内' => '例：暗号資産（BTC・JPYC）でお支払いいただけます。（使える通貨がなければ空）'];
    }

    protected function vars(): array
    {
        $i = $this->invoice;
        $coins = PaymentView::list($i->merchant->enabled_currencies ?? []);

        return ['店舗名' => $i->merchant->store_name, '請求番号' => $i->number, '件名' => $i->title, '請求額' => PaymentView::yen($i->total_jpy),
            '支払期限' => $i->due_on?->format('Y-m-d'), '支払通貨の案内' => $coins ? __('暗号資産（:currencies）でお支払いいただけます。', ['currencies' => $coins]) : ''];
    }

    protected function greeting(): string
    {
        // English opens with "Dear" and the name alone (addressee() leaves the Japanese honorific out in English).
        return app()->getLocale() === 'en' ? 'Dear '.$this->invoice->addressee().',' : $this->invoice->addressee();
    }

    protected function rows(): array
    {
        $i = $this->invoice;

        return [__('請求番号') => $i->number, __('件名') => $i->title, __('ご請求金額（税込）') => PaymentView::yen($i->total_jpy), __('お支払期限') => $i->due_on->format('Y-m-d')];
    }

    protected function button(): ?array
    {
        return [__('請求書を確認して支払う'), $this->invoice->url().(app()->getLocale() === 'en' ? '?lang=en' : '')];
    }
}
