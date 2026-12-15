<?php

namespace App\Mail;

use App\Models\AgentChangeRequest;
use App\Support\Portal;

/** Tells the agent that its change request was approved (and applied) or rejected. */
class AgentChangeRequestMail extends SystemMail
{
    public const LABEL = '代理店情報の変更申請の結果';

    public const RECIPIENT = '代理店';

    public function __construct(public AgentChangeRequest $change) {}

    public static function texts(): array
    {
        return [
            'approved' => ['label' => '承認', 'subject' => '【みなペイ Crypto】代理店情報の変更申請を承認しました',
                'intro' => ['代理店情報の変更申請を承認し、登録内容に反映しました。'], 'outro' => []],
            'rejected' => ['label' => '承認できず', 'subject' => '【みなペイ Crypto】代理店情報の変更申請を承認できませんでした',
                'intro' => ['代理店情報の変更申請を確認しましたが、承認できませんでした。内容をご確認のうえ、必要であれば改めて申請してください。'], 'outro' => []],
        ];
    }

    public static function placeholders(): array
    {
        return ['代理店名' => '代理店の会社名', '代理店コード' => '例：A-0001'];
    }

    public function variant(): string
    {
        return $this->change->status === 'approved' ? 'approved' : 'rejected';
    }

    protected function vars(): array
    {
        return ['代理店名' => $this->change->agent->company, '代理店コード' => $this->change->agent->code];
    }

    protected function greeting(): string
    {
        return $this->change->agent->company.' 御中';
    }

    protected function rows(): array
    {
        $rows = ['代理店コード' => $this->change->agent->code, '申請日時' => $this->change->created_at->format('Y-m-d H:i'), '項目' => $this->change->summary()];
        if ($this->change->comment) {
            $rows['運営からのコメント'] = $this->change->comment;
        }

        return $rows;
    }

    protected function button(): ?array
    {
        return ['代理店情報を開く', Portal::Agent->route('profile')];
    }
}
