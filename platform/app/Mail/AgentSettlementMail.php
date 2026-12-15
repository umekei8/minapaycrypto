<?php

namespace App\Mail;

use App\Models\AgentSettlement;
use App\Models\MonthClose;
use App\Support\PaymentView;
use App\Support\Portal;

/** To the agent when a month is settled: payment notice or invoice for the shortfall. */
class AgentSettlementMail extends SystemMail
{
    public const LABEL = '代理店報酬の精算結果';

    public const RECIPIENT = '代理店';

    public function __construct(public AgentSettlement $settlement) {}

    public static function texts(): array
    {
        return [
            'payout' => ['label' => 'お支払い', 'subject' => '【みなペイ Crypto】{対象月}分 代理店報酬のお支払い通知',
                'intro' => ['{対象月}分の代理店報酬が確定しました。月額費用を差し引いた金額を、下記の支払日にお振り込みします。'],
                'outro' => ['{振込先未登録の案内}']],
            'invoice' => ['label' => '差額のご請求', 'subject' => '【みなペイ Crypto】{対象月}分 月額費用のご請求',
                'intro' => ['{対象月}分の報酬が月額費用に満たなかったため、差額をご請求します。期限までにお振り込みください。'], 'outro' => []],
            'none' => ['label' => '精算なし（同額）', 'subject' => '【みなペイ Crypto】{対象月}分 代理店報酬の精算結果',
                'intro' => ['{対象月}分の報酬と月額費用が同額のため、お支払い・ご請求はありません。'], 'outro' => []],
        ];
    }

    public static function placeholders(): array
    {
        return ['代理店名' => '代理店の会社名', '対象月' => '例：2026年11月', '精算番号' => '例：AS-2026-11-0001',
            '振込先未登録の案内' => '報酬の振込先口座が未登録のときだけ入る一文（登録済みなら空）'];
    }

    public function variant(): string
    {
        return in_array($this->settlement->kind, ['payout', 'invoice'], true) ? $this->settlement->kind : 'none';
    }

    protected function vars(): array
    {
        $s = $this->settlement;

        return ['代理店名' => $s->agent->company, '対象月' => MonthClose::label($s->period), '精算番号' => $s->number,
            '振込先未登録の案内' => $s->kind === 'payout' && ! $s->bank ? '報酬の振込先口座が未登録です。お手数ですが、サポートまで振込先をご連絡ください。' : ''];
    }

    protected function greeting(): string
    {
        return $this->settlement->agent->company.' 御中';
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
}
