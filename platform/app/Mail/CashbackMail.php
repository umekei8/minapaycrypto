<?php

namespace App\Mail;

use App\Models\MerchantCashback;
use App\Models\MonthClose;
use App\Support\PaymentView;

/** To the merchant when a month's cashback is confirmed for transfer (no bank details in the mail). */
class CashbackMail extends SystemMail
{
    public function __construct(public MerchantCashback $cashback) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】'.MonthClose::label($this->cashback->period).'分キャッシュバックのお知らせ';
    }

    protected function greeting(): string
    {
        return $this->cashback->merchant->store_name.' 御中';
    }

    protected function intro(): array
    {
        return [MonthClose::label($this->cashback->period).'分のキャッシュバックが確定しました。ご登録の口座へお振り込みします。'];
    }

    protected function rows(): array
    {
        $c = $this->cashback;

        return array_filter([
            '明細番号' => $c->number,
            '対象の決済' => $c->payment_count.'件',
            '今月のキャッシュバック' => PaymentView::yen($c->amount_jpy),
            '前月までの繰越' => $c->carried_in_jpy ? PaymentView::yen($c->carried_in_jpy) : null,
            'お振込額' => PaymentView::yen($c->total_jpy),
            'お振込予定日' => $c->due_on->format('Y-m-d'),
        ], fn ($v) => $v !== null);
    }

    protected function button(): ?array
    {
        return ['明細を見る', route('merchant.cashback.show', $this->cashback->period)];
    }
}
