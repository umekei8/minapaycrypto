<?php

namespace App\Mail;

/** システム管理 → メール送信履歴: checks that mail from this server reaches an address. */
class TestMail extends SystemMail
{
    public const LABEL = 'テストメール';

    public const RECIPIENT = '運営';

    public function __construct(public string $by, public string $at) {}

    public static function texts(): array
    {
        return [
            'default' => ['label' => 'テストメール', 'subject' => '【みなペイ Crypto】テストメール',
                'intro' => ['みなペイ Crypto のサーバーから送ったテストメールです。このメールが届いていれば、このアドレスへのメール送信はできています。'],
                'outro' => ['迷惑メールのフォルダに入っていた場合は、受信側の設定で「迷惑メールではない」にしてください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['送信者' => 'テストメールを送った運営スタッフ', '送信日時' => '例：2026-12-15 10:00'];
    }

    protected function vars(): array
    {
        return ['送信者' => $this->by, '送信日時' => $this->at];
    }

    protected function greeting(): string
    {
        return 'ご担当者 様';
    }

    protected function rows(): array
    {
        return ['送信者' => $this->by, '送信日時' => $this->at];
    }
}
