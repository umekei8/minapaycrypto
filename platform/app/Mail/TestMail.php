<?php

namespace App\Mail;

/** システム管理 → メール送信履歴: checks that mail from this server reaches an address. */
class TestMail extends SystemMail
{
    public function __construct(public string $by, public string $at) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】テストメール';
    }

    protected function greeting(): string
    {
        return 'ご担当者 様';
    }

    protected function intro(): array
    {
        return ['みなペイ Crypto のサーバーから送ったテストメールです。このメールが届いていれば、このアドレスへのメール送信はできています。'];
    }

    protected function rows(): array
    {
        return ['送信者' => $this->by, '送信日時' => $this->at];
    }

    protected function outro(): array
    {
        return ['迷惑メールのフォルダに入っていた場合は、受信側の設定で「迷惑メールではない」にしてください。'];
    }
}
