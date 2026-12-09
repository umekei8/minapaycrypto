<?php

namespace App\Mail;

use App\Models\AgentApplication;

/** Mails to an agent applicant: received, documents requested again, rejected (approval sends the password-setup mail instead). */
class AgentApplicationMail extends SystemMail
{
    public function __construct(public AgentApplication $app, public string $kind, public ?string $url = null) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】'.match ($this->kind) {
            'received' => '代理店お申込みを受け付けました',
            'documents' => '書類の再提出のお願い',
            default => '代理店お申込みの審査結果について',
        }.'（'.$this->app->public_id.'）';
    }

    protected function greeting(): string
    {
        return $this->app->representative.' 様';
    }

    protected function intro(): array
    {
        return match ($this->kind) {
            'received' => [$this->app->source === 'merchant'
                ? 'みなペイ Crypto 代理店のお申込みを受け付けました。ご登録済みの加盟店情報をもとに審査を行い、結果をメールでお知らせします。'
                : 'みなペイ Crypto 代理店のお申込みを受け付けました。代理店のご登録にあわせて加盟店審査（本人確認書類の確認・反社会的勢力の確認・事業内容の確認）を行い、結果をメールでお知らせします。加盟店審査の後、加盟店管理画面のご案内をお送りし、代理店の機能もそこからご利用いただけます。'],
            'documents' => ['お申込みいただいた書類について、再提出をお願いします。下のボタンのページから、該当する書類をアップロードしてください。'],
            default => ['お申込みいただいた件について審査いたしましたが、誠に恐れ入りますが、今回はお申込みをお受けできないこととなりました。'],
        };
    }

    protected function rows(): array
    {
        return ['申込ID' => $this->app->public_id, '会社名・屋号' => $this->app->company]
            + ($this->kind === 'documents' && $this->app->decision_reason ? ['理由' => $this->app->decision_reason] : []);
    }

    protected function button(): ?array
    {
        return $this->kind === 'documents' && $this->url ? ['書類を再提出する', $this->url] : null;
    }

    protected function outro(): array
    {
        return match ($this->kind) {
            'received' => ['お心当たりのない場合は、このメールを破棄してください。'],
            'documents' => ['このページは14日間有効です。期限が切れた場合は、申込IDを添えて '.config('operator.support_email').' までお問い合わせください。'],
            default => ['審査の内容についてのお問い合わせにはお答えできかねます。ご了承ください。'],
        };
    }
}
