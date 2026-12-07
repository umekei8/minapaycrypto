<?php

namespace App\Mail;

/** Confirmation code for registering or changing a receiving wallet (the address is not in the mail). */
class WalletCodeMail extends SystemMail
{
    public function __construct(public string $name, public string $currency, public string $code, public int $minutes) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】受取ウォレット登録の確認コード '.$this->code;
    }

    protected function greeting(): string
    {
        return $this->name.' 様';
    }

    protected function intro(): array
    {
        return ['受取ウォレット（'.$this->currency.'）の登録・変更の確認コードです。加盟店管理画面に入力してください。'];
    }

    protected function code(): ?string
    {
        return $this->code;
    }

    protected function outro(): array
    {
        return [
            '有効期限は'.$this->minutes.'分です。入力する前に、画面に表示されたアドレスが、ご自身のウォレットアプリのアドレスと一致することを確認してください。',
            'この操作に覚えがない場合は、コードを入力せず、すぐにパスワードを変更してください。みなペイ Crypto の担当者がコードをお尋ねすることはありません。',
        ];
    }
}
