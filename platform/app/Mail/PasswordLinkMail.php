<?php

namespace App\Mail;

use App\Support\Portal;

/** Password setup (new account) or reset link. */
class PasswordLinkMail extends SystemMail
{
    public function __construct(public Portal $portal, public string $name, public string $url, public bool $invite, public int $validFor, public array $details = []) {}

    protected function subjectLine(): string
    {
        return $this->invite
            ? '【みなペイ Crypto】'.$this->portal->label().'のアカウントを作成しました'
            : '【みなペイ Crypto】パスワード再設定のご案内';
    }

    protected function greeting(): string
    {
        return $this->name.' 様';
    }

    protected function intro(): array
    {
        return $this->invite
            ? [$this->portal->label().'のアカウントを作成しました。下のボタンからパスワードを設定してください。']
            : [$this->portal->label().'のパスワード再設定の申請を受け付けました。下のボタンから再設定してください。'];
    }

    protected function rows(): array
    {
        return $this->details;
    }

    protected function button(): ?array
    {
        return [$this->invite ? 'パスワードを設定する' : 'パスワードを再設定する', $this->url];
    }

    protected function outro(): array
    {
        return $this->invite
            ? ['このリンクの有効期限は'.$this->validFor.'時間です。期限が過ぎた場合は、管理者に再送を依頼してください。', 'ログイン時は、パスワードのあとにメールで届く確認コードを入力します。']
            : ['このリンクの有効期限は'.$this->validFor.'分です。', 'お心当たりがない場合は、このメールを破棄してください。パスワードは変更されません。'];
    }
}
