<?php

namespace App\Mail;

use App\Support\Portal;

class LoginCodeMail extends SystemMail
{
    public function __construct(public Portal $portal, public string $name, public string $code, public int $minutes) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】ログイン確認コード '.$this->code;
    }

    protected function greeting(): string
    {
        return $this->name.' 様';
    }

    protected function intro(): array
    {
        return [$this->portal->label().'へのログイン確認コードです。'];
    }

    protected function code(): ?string
    {
        return $this->code;
    }

    protected function outro(): array
    {
        return [
            '有効期限は'.$this->minutes.'分です。このコードを他の人に伝えないでください。みなペイ Crypto の担当者がコードをお尋ねすることはありません。',
            'ログインした覚えがない場合は、パスワードが第三者に知られている可能性があります。すぐにパスワードを変更してください。',
        ];
    }
}
