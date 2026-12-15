<?php

namespace App\Mail;

use App\Support\Portal;

class LoginCodeMail extends SystemMail
{
    public const LABEL = 'ログイン確認コード';

    public const RECIPIENT = '担当者';

    public function __construct(public Portal $portal, public string $name, public string $code, public int $minutes) {}

    /** The subject carries the one-time code, so it stays in code and is not editable (no code placeholder). */
    public static function texts(): array
    {
        return [
            'default' => ['label' => '確認コード',
                'intro' => ['{画面名}へのログイン確認コードです。'],
                'outro' => ['有効期限は{有効期限}分です。このコードを他の人に伝えないでください。みなペイ Crypto の担当者がコードをお尋ねすることはありません。',
                    'ログインした覚えがない場合は、パスワードが第三者に知られている可能性があります。すぐにパスワードを変更してください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['名前' => '受信者の名前', '画面名' => '例：加盟店管理画面', '有効期限' => 'コードの有効期限（分）。例：10'];
    }

    protected function vars(): array
    {
        return ['名前' => $this->name, '画面名' => $this->portal->label(), '有効期限' => $this->minutes];
    }

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】ログイン確認コード '.$this->code;
    }

    protected function greeting(): string
    {
        return $this->name.' 様';
    }

    protected function code(): ?string
    {
        return $this->code;
    }
}
