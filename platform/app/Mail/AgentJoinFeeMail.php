<?php

namespace App\Mail;

use App\Models\AgentJoinFee;
use App\Support\PaymentView;
use App\Support\Portal;
use Illuminate\Support\Facades\URL;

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
        return $this->fee->agent->status === 'awaiting_fee'
            ? ['代理店加盟金の請求書を発行しました。下のボタンから請求書をご確認のうえ、支払期限までにお振込みください。', $this->fee->agent->merchant_id
                ? 'ご入金を確認しましたら、加盟店管理画面から代理店の機能をご利用いただけるようになります（ご案内をお送りします）。'
                : 'ご入金を確認しましたら、代理店管理画面のパスワード設定のご案内をお送りします。']
            : ['代理店加盟金の請求書を発行しました。代理店管理画面で請求書をご確認のうえ、支払期限までにお振込みください。'];
    }

    protected function rows(): array
    {
        $f = $this->fee;

        return ['請求番号' => $f->number, 'ランク' => $f->rank['code'].' '.$f->rank['name'], 'ご請求金額（税込）' => PaymentView::yen($f->amount_jpy),
            '支払期限' => $f->due_on->format('Y-m-d')];
    }

    protected function button(): ?array
    {
        // An agent waiting for this payment cannot log in yet: it gets a signed link instead.
        return ['請求書を見る', $this->fee->agent->status === 'awaiting_fee'
            ? URL::temporarySignedRoute('agent.join-fees.signed', now()->addDays(60), ['fee' => $this->fee])
            : Portal::Agent->route('join-fees.show', $this->fee)];
    }
}
