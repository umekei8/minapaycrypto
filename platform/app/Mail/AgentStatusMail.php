<?php

namespace App\Mail;

use App\Models\Agent;
use App\Support\Portal;

/** Tells an agent that its account was suspended or resumed by the operator. */
class AgentStatusMail extends SystemMail
{
    public function __construct(public Agent $agent, public bool $suspended, public string $reason) {}

    protected function subjectLine(): string
    {
        return $this->suspended ? '【みなペイ Crypto】代理店アカウントのご利用を停止しました' : '【みなペイ Crypto】代理店アカウントのご利用を再開しました';
    }

    protected function greeting(): string
    {
        return $this->agent->company.' 御中';
    }

    protected function intro(): array
    {
        return $this->suspended
            ? ['代理店アカウントのご利用を停止しました。停止中は代理店管理画面にログインできません。紹介済みの加盟店は、これまでどおり決済を利用できます。']
            : ['代理店アカウントのご利用を再開しました。代理店管理画面に、これまでどおりログインできます。'];
    }

    protected function rows(): array
    {
        return ['代理店コード' => $this->agent->code, '理由' => $this->reason];
    }

    protected function button(): ?array
    {
        return $this->suspended ? null : ['代理店管理画面を開く', Portal::Agent->route('login')];
    }

    protected function outro(): array
    {
        return ['ご不明な点は、'.config('operator.support_email').' までお問い合わせください。'];
    }
}
