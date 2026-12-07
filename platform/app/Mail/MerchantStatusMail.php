<?php

namespace App\Mail;

use App\Models\Merchant;
use App\Support\Portal;

/** Tells a merchant that its account was suspended or resumed by the operator. */
class MerchantStatusMail extends SystemMail
{
    public function __construct(public Merchant $merchant, public bool $suspended, public string $reason) {}

    protected function subjectLine(): string
    {
        return $this->suspended ? '【みなペイ Crypto】ご利用を停止しました' : '【みなペイ Crypto】ご利用を再開しました';
    }

    protected function greeting(): string
    {
        return $this->merchant->store_name.' 御中';
    }

    protected function intro(): array
    {
        return $this->suspended
            ? ['加盟店アカウントのご利用を停止しました。停止中は、加盟店管理画面へのログインと、決済端末・オンラインでの決済ができません。']
            : ['加盟店アカウントのご利用を再開しました。加盟店管理画面へのログインと決済が、これまでどおりご利用いただけます。'];
    }

    protected function rows(): array
    {
        return ['加盟店コード' => $this->merchant->code, '理由' => $this->reason];
    }

    protected function button(): ?array
    {
        return $this->suspended ? null : ['加盟店管理画面を開く', Portal::Merchant->route('login')];
    }

    protected function outro(): array
    {
        return ['ご不明な点は、運営までお問い合わせください。'];
    }
}
