<?php

namespace App\Mail;

use App\Support\Portal;

/** Password setup (new account) or reset link. */
class PasswordLinkMail extends SystemMail
{
    public const LABEL = 'パスワード設定・再設定のご案内';

    public const RECIPIENT = '担当者';

    public function __construct(public Portal $portal, public string $name, public string $url, public bool $invite, public int $validFor, public array $details = []) {}

    public static function texts(): array
    {
        return [
            'invite' => ['label' => 'アカウント作成（パスワード設定）', 'subject' => '【みなペイ Crypto】{画面名}のアカウントを作成しました',
                'intro' => ['{画面名}のアカウントを作成しました。下のボタンからパスワードを設定してください。'],
                'outro' => ['このリンクの有効期限は{有効期限}時間です。期限が過ぎた場合は、管理者に再送を依頼してください。', 'ログイン時は、パスワードのあとにメールで届く確認コードを入力します。']],
            'reset' => ['label' => 'パスワード再設定', 'subject' => '【みなペイ Crypto】パスワード再設定のご案内',
                'intro' => ['{画面名}のパスワード再設定の申請を受け付けました。下のボタンから再設定してください。'],
                'outro' => ['このリンクの有効期限は{有効期限}分です。', 'お心当たりがない場合は、このメールを破棄してください。パスワードは変更されません。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['名前' => '受信者の名前', '画面名' => '例：加盟店管理画面', '有効期限' => 'リンクの有効期限の数字（アカウント作成は時間、再設定は分）。例：72'];
    }

    public function variant(): string
    {
        return $this->invite ? 'invite' : 'reset';
    }

    protected function vars(): array
    {
        return ['名前' => $this->name, '画面名' => $this->portal->label(), '有効期限' => $this->validFor];
    }

    protected function greeting(): string
    {
        return $this->name.' 様';
    }

    protected function rows(): array
    {
        return $this->details;
    }

    protected function button(): ?array
    {
        return [$this->invite ? 'パスワードを設定する' : 'パスワードを再設定する', $this->url];
    }
}
