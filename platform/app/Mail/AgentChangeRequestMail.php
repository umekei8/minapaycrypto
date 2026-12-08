<?php

namespace App\Mail;

use App\Models\AgentChangeRequest;
use App\Support\Portal;

/** Tells the agent that its change request was approved (and applied) or rejected. */
class AgentChangeRequestMail extends SystemMail
{
    public function __construct(public AgentChangeRequest $change) {}

    private function approved(): bool
    {
        return $this->change->status === 'approved';
    }

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】代理店情報の変更申請を'.($this->approved() ? '承認しました' : '承認できませんでした');
    }

    protected function greeting(): string
    {
        return $this->change->agent->company.' 御中';
    }

    protected function intro(): array
    {
        return [$this->approved() ? '代理店情報の変更申請を承認し、登録内容に反映しました。'
            : '代理店情報の変更申請を確認しましたが、承認できませんでした。内容をご確認のうえ、必要であれば改めて申請してください。'];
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
