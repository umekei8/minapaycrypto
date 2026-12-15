<?php

namespace App\Mail;

/** Confirmation code for registering or changing a receiving wallet (the address is not in the mail). */
class WalletCodeMail extends SystemMail
{
    public const LABEL = '受取ウォレット登録の確認コード';

    public const RECIPIENT = '加盟店';

    public function __construct(public string $name, public string $currency, public string $code, public int $minutes) {}

    /** The subject carries the one-time code, so it stays in code and is not editable (no code placeholder). */
    public static function texts(): array
    {
        return [
            'default' => ['label' => '確認コード',
                'intro' => ['受取ウォレット（{通貨}）の登録・変更の確認コードです。加盟店管理画面に入力してください。'],
                'outro' => ['有効期限は{有効期限}分です。入力する前に、画面に表示されたアドレスが、ご自身のウォレットアプリのアドレスと一致することを確認してください。',
                    'この操作に覚えがない場合は、コードを入力せず、すぐにパスワードを変更してください。みなペイ Crypto の担当者がコードをお尋ねすることはありません。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['名前' => '受信者の名前', '通貨' => '例：USDC', '有効期限' => 'コードの有効期限（分）。例：10'];
    }

    protected function vars(): array
    {
        return ['名前' => $this->name, '通貨' => $this->currency, '有効期限' => $this->minutes];
    }

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】受取ウォレット登録の確認コード '.$this->code;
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
