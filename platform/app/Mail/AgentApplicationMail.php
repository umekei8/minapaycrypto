<?php

namespace App\Mail;

use App\Models\AgentApplication;

/** Mails to an agent applicant: received, rejected (approval sends the password-setup mail instead). */
class AgentApplicationMail extends SystemMail
{
    public function __construct(public AgentApplication $app, public string $kind) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】'.($this->kind === 'received' ? '代理店お申込みを受け付けました' : '代理店お申込みの審査結果について').'（'.$this->app->public_id.'）';
    }

    protected function greeting(): string
    {
        return $this->app->representative.' 様';
    }

    protected function intro(): array
    {
        return $this->kind === 'received'
            ? ['みなペイ Crypto 代理店のお申込みを受け付けました。内容と書類を確認し、審査のうえ結果をメールでお知らせします。']
            : ['お申込みいただいた件について審査いたしましたが、誠に恐れ入りますが、今回はお申込みをお受けできないこととなりました。'];
    }

    protected function rows(): array
    {
        return ['申込ID' => $this->app->public_id, '会社名・屋号' => $this->app->company];
    }

    protected function outro(): array
    {
        return $this->kind === 'received' ? ['お心当たりのない場合は、このメールを破棄してください。'] : ['審査の内容についてのお問い合わせにはお答えできかねます。ご了承ください。'];
    }
}
