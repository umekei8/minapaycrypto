<?php

namespace App\Mail;

use App\Models\AgentSettlement;
use App\Models\MonthClose;
use App\Support\PaymentView;
use App\Support\Portal;

/** To the agent when a month is settled: payment notice or invoice for the shortfall. */
class AgentSettlementMail extends SystemMail
{
    public function __construct(public AgentSettlement $settlement) {}

    protected function subjectLine(): string
    {
        $s = $this->settlement;

        return '【みなペイ Crypto】'.MonthClose::label($s->period).'分 '.match ($s->kind) {
            'payout' => '代理店報酬のお支払い通知',
            'invoice' => '月額費用のご請求',
            default => '代理店報酬の精算結果',
        };
    }

    protected function greeting(): string
    {
        return $this->settlement->agent->company.' 御中';
    }

    protected function intro(): array
    {
        $s = $this->settlement;

        return [match ($s->kind) {
            'payout' => MonthClose::label($s->period).'分の代理店報酬が確定しました。月額費用を差し引いた金額を、下記の支払日にお振り込みします。',
            'invoice' => MonthClose::label($s->period).'分の報酬が月額費用に満たなかったため、差額をご請求します。期限までにお振り込みください。',
            default => MonthClose::label($s->period).'分の報酬と月額費用が同額のため、お支払い・ご請求はありません。',
        }];
    }

    protected function rows(): array
    {
        $s = $this->settlement;
        $rows = ['番号' => $s->number, '報酬合計' => PaymentView::yen($s->rewards()), '月額費用（税込）' => '−'.PaymentView::yen($s->monthly_fee)];
        if ($s->kind === 'payout') {
            $rows += ['お支払い金額' => PaymentView::yen($s->amount()), 'お支払い予定日' => $s->due_on->format('Y-m-d')];
        } elseif ($s->kind === 'invoice') {
            $rows += ['ご請求金額' => PaymentView::yen($s->amount()), 'お支払い期限' => $s->due_on->format('Y-m-d')];
        }

        return $rows;
    }

    protected function button(): ?array
    {
        return [$this->settlement->kind === 'invoice' ? '請求書を見る' : '明細を見る', Portal::Agent->route('rewards.settlement', $this->settlement)];
    }

    protected function outro(): array
    {
        return $this->settlement->kind === 'payout' && ! $this->settlement->bank
            ? ['報酬の振込先口座が未登録です。お手数ですが、サポートまで振込先をご連絡ください。'] : [];
    }
}
