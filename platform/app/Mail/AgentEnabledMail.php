<?php

namespace App\Mail;

use App\Models\Agent;
use App\Support\Portal;

/** To an agent that is also a merchant: the agent features are open from the merchant portal (no separate password). */
class AgentEnabledMail extends SystemMail
{
    public function __construct(public Agent $agent) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】代理店機能のご利用を開始しました（'.$this->agent->code.'）';
    }

    protected function greeting(): string
    {
        return $this->agent->representative.' 様';
    }

    protected function intro(): array
    {
        return ['代理店のご登録が完了しました。加盟店管理画面に、いつものログインID・パスワードでログインすると、メニューの「代理店」から代理店の機能（紹介URL・紹介加盟店・報酬・端末の仕入れなど）をご利用いただけます。'];
    }

    protected function rows(): array
    {
        return ['代理店コード' => $this->agent->code, 'ランク' => $this->agent->rank->code.' '.$this->agent->rank->name];
    }

    protected function button(): ?array
    {
        return ['加盟店管理画面にログイン', Portal::Merchant->route('login')];
    }

    protected function outro(): array
    {
        return ['お心当たりのない場合は、運営までお問い合わせください。'];
    }
}
