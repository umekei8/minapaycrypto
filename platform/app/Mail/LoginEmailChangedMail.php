<?php

namespace App\Mail;

use App\Models\MerchantUser;
use App\Support\Portal;

/** Sent to the previous and the new address when the operator changes a merchant user's login email. */
class LoginEmailChangedMail extends SystemMail
{
    public const LABEL = 'ログイン用メールアドレスの変更';

    public const RECIPIENT = '加盟店';

    public function __construct(public MerchantUser $user, public string $old, public string $new, public bool $toNew, public string $at) {}

    public static function texts(): array
    {
        return [
            'new' => ['label' => '新しいアドレス宛て', 'subject' => '【みなペイ Crypto】ログイン用メールアドレスを変更しました',
                'intro' => ['運営にて、加盟店管理画面へのログインに使うメールアドレスを、このアドレスに変更しました。次回から、このメールアドレスと今までのパスワードでログインしてください。'],
                'outro' => ['お心当たりがない場合は、運営までご連絡ください。']],
            'old' => ['label' => '元のアドレス宛て', 'subject' => '【みなペイ Crypto】ログイン用メールアドレスが変更されました',
                'intro' => ['運営にて、加盟店管理画面へのログインに使うメールアドレスを変更しました。このアドレスでは、今後ログインできません。'],
                'outro' => ['お心当たりがない場合は、すぐに運営までご連絡ください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['名前' => '受信者の名前', '店舗名' => '加盟店の店舗名', '加盟店コード' => '例：M-0001', '日時' => '変更の日時'];
    }

    public function variant(): string
    {
        return $this->toNew ? 'new' : 'old';
    }

    protected function vars(): array
    {
        return ['名前' => $this->user->name, '店舗名' => $this->user->merchant->store_name, '加盟店コード' => $this->user->merchant->code, '日時' => $this->at];
    }

    protected function greeting(): string
    {
        return $this->user->name.' 様';
    }

    protected function rows(): array
    {
        return ['加盟店コード' => $this->user->merchant->code, '変更前' => $this->old, '変更後' => $this->new, '日時' => $this->at];
    }

    protected function button(): ?array
    {
        return $this->toNew ? ['加盟店管理画面にログイン', Portal::Merchant->route('login')] : null;
    }
}
