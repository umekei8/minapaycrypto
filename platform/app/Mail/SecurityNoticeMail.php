<?php

namespace App\Mail;

use App\Support\Portal;

/** Sent to the user whenever a security setting of their account changes. */
class SecurityNoticeMail extends SystemMail
{
    public function __construct(public Portal $portal, public string $name, public string $event, public ?string $ip, public string $at) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】セキュリティに関わる変更のお知らせ';
    }

    protected function greeting(): string
    {
        return $this->name.' 様';
    }

    protected function intro(): array
    {
        return [$this->portal->label().'のアカウントで、次の変更が行われました。'];
    }

    protected function rows(): array
    {
        return ['内容' => $this->event, '日時' => $this->at, 'IPアドレス' => $this->ip ?? '不明'];
    }

    protected function button(): ?array
    {
        return ['ログインして確認する', $this->portal->route('login')];
    }

    protected function outro(): array
    {
        return ['ご自身の操作であれば、対応は不要です。お心当たりがない場合は、すぐにパスワードを変更し、運営までご連絡ください。'];
    }
}
