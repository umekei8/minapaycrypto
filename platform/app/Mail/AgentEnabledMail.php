<?php

namespace App\Mail;

use App\Models\Agent;
use App\Support\Portal;

/** To an agent that is also a merchant: the agent features are open from the merchant portal (no separate password). */
class AgentEnabledMail extends SystemMail
{
    public const LABEL = '代理店機能の利用開始（加盟店を兼ねる代理店）';

    public const RECIPIENT = '代理店';

    public function __construct(public Agent $agent) {}

    public static function texts(): array
    {
        return [
            'default' => ['label' => '利用開始', 'subject' => '【みなペイ Crypto】代理店機能のご利用を開始しました（{代理店コード}）',
                'intro' => ['代理店のご登録が完了しました。加盟店管理画面に、いつものログインID・パスワードでログインすると、メニューの「代理店」から代理店の機能（紹介URL・紹介加盟店・報酬・端末の仕入れなど）をご利用いただけます。'],
                'outro' => ['お心当たりのない場合は、運営までお問い合わせください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['代理店名' => '代理店の会社名', '代表者名' => '代理店の代表者名', '代理店コード' => '例：A-0001'];
    }

    protected function vars(): array
    {
        return ['代理店名' => $this->agent->company, '代表者名' => $this->agent->representative, '代理店コード' => $this->agent->code];
    }

    protected function greeting(): string
    {
        return $this->agent->representative.' 様';
    }

    protected function rows(): array
    {
        return ['代理店コード' => $this->agent->code, 'ランク' => $this->agent->rank->code.' '.$this->agent->rank->name];
    }

    protected function button(): ?array
    {
        return ['加盟店管理画面にログイン', Portal::Merchant->route('login')];
    }
}
