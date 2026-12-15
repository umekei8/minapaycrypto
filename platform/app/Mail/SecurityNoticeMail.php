<?php

namespace App\Mail;

use App\Support\Portal;

/** Sent to the user whenever a security setting of their account changes. */
class SecurityNoticeMail extends SystemMail
{
    public const LABEL = 'セキュリティに関わる変更のお知らせ';

    public const RECIPIENT = '担当者';

    public function __construct(public Portal $portal, public string $name, public string $event, public ?string $ip, public string $at) {}

    public static function texts(): array
    {
        return [
            'default' => ['label' => '変更のお知らせ', 'subject' => '【みなペイ Crypto】セキュリティに関わる変更のお知らせ',
                'intro' => ['{画面名}のアカウントで、次の変更が行われました。'],
                'outro' => ['ご自身の操作であれば、対応は不要です。お心当たりがない場合は、すぐにパスワードを変更し、運営までご連絡ください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['名前' => '受信者の名前', '画面名' => '例：加盟店管理画面', '変更内容' => '例：パスワードの変更', '日時' => '変更の日時'];
    }

    protected function vars(): array
    {
        return ['名前' => $this->name, '画面名' => $this->portal->label(), '変更内容' => $this->event, '日時' => $this->at];
    }

    protected function greeting(): string
    {
        return $this->name.' 様';
    }

    protected function rows(): array
    {
        return ['内容' => $this->event, '日時' => $this->at, 'IPアドレス' => $this->ip ?? '不明'];
    }

    protected function button(): ?array
    {
        return ['ログインして確認する', $this->portal->route('login')];
    }
}
