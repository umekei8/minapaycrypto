<?php

namespace App\Mail;

use App\Models\Agent;
use App\Support\Portal;

/** Tells an agent that its account was suspended or resumed by the operator. */
class AgentStatusMail extends SystemMail
{
    public const LABEL = '代理店の利用停止・再開';

    public const RECIPIENT = '代理店';

    public function __construct(public Agent $agent, public bool $suspended, public string $reason) {}

    public static function texts(): array
    {
        $outro = ['ご不明な点は、{問い合わせ先} までお問い合わせください。'];

        return [
            'suspended' => ['label' => '停止', 'subject' => '【みなペイ Crypto】代理店アカウントのご利用を停止しました',
                'intro' => ['代理店アカウントのご利用を停止しました。停止中は代理店管理画面にログインできません。紹介済みの加盟店は、これまでどおり決済を利用できます。'],
                'outro' => $outro],
            'resumed' => ['label' => '再開', 'subject' => '【みなペイ Crypto】代理店アカウントのご利用を再開しました',
                'intro' => ['代理店アカウントのご利用を再開しました。代理店管理画面に、これまでどおりログインできます。'],
                'outro' => $outro],
        ];
    }

    public static function placeholders(): array
    {
        return ['代理店名' => '代理店の会社名', '代理店コード' => '例：A-0001', '問い合わせ先' => '運営のサポート用メールアドレス'];
    }

    public function variant(): string
    {
        return $this->suspended ? 'suspended' : 'resumed';
    }

    protected function vars(): array
    {
        return ['代理店名' => $this->agent->company, '代理店コード' => $this->agent->code, '問い合わせ先' => config('operator.support_email')];
    }

    protected function greeting(): string
    {
        return $this->agent->company.' 御中';
    }

    protected function rows(): array
    {
        return ['代理店コード' => $this->agent->code, '理由' => $this->reason];
    }

    protected function button(): ?array
    {
        return $this->suspended ? null : ['代理店管理画面を開く', Portal::Agent->route('login')];
    }
}
