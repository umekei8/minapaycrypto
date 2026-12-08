<?php

namespace App\Mail;

use App\Models\AgentJoinFee;
use App\Support\PaymentView;
use App\Support\Portal;

/** 加盟金の請求書の発行 (the bank account stays on the invoice page, not in the mail). */
class AgentJoinFeeMail extends SystemMail
{
    public function __construct(public AgentJoinFee $fee) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】加盟金のご請求（'.$this->fee->number.'）';
    }

    protected function greeting(): string
    {
        return $this->fee->agent->company.' 御中';
    }

    protected function intro(): array
    {
        return ['代理店加盟金の請求書を発行しました。代理店管理画面で請求書をご確認のうえ、支払期限までにお振込みください。'];
    }

    protected function rows(): array
    {
        $f = $this->fee;

        return ['請求番号' => $f->number, 'ランク' => $f->rank['code'].' '.$f->rank['name'], 'ご請求金額（税込）' => PaymentView::yen($f->amount_jpy),
            '支払期限' => $f->due_on->format('Y-m-d')];
    }

    protected function button(): ?array
    {
        return ['請求書を見る', Portal::Agent->route('join-fees.show', $this->fee)];
    }
}
