<?php

namespace App\Mail;

use App\Models\Merchant;
use App\Support\Portal;

/** Tells a merchant that its account was suspended or resumed by the operator. */
class MerchantStatusMail extends SystemMail
{
    public const LABEL = '加盟店の利用停止・再開';

    public const RECIPIENT = '加盟店';

    public function __construct(public Merchant $merchant, public bool $suspended, public string $reason) {}

    public static function texts(): array
    {
        return [
            'suspended' => ['label' => '停止', 'subject' => '【みなペイ Crypto】ご利用を停止しました',
                'intro' => ['加盟店アカウントのご利用を停止しました。停止中は、加盟店管理画面へのログインと、決済端末・オンラインでの決済ができません。'],
                'outro' => ['ご不明な点は、運営までお問い合わせください。']],
            'resumed' => ['label' => '再開', 'subject' => '【みなペイ Crypto】ご利用を再開しました',
                'intro' => ['加盟店アカウントのご利用を再開しました。加盟店管理画面へのログインと決済が、これまでどおりご利用いただけます。'],
                'outro' => ['ご不明な点は、運営までお問い合わせください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['店舗名' => '加盟店の店舗名', '加盟店コード' => '例：M-0001'];
    }

    public function variant(): string
    {
        return $this->suspended ? 'suspended' : 'resumed';
    }

    protected function vars(): array
    {
        return ['店舗名' => $this->merchant->store_name, '加盟店コード' => $this->merchant->code];
    }

    protected function greeting(): string
    {
        return $this->merchant->store_name.' 御中';
    }

    protected function rows(): array
    {
        return ['加盟店コード' => $this->merchant->code, '理由' => $this->reason];
    }

    protected function button(): ?array
    {
        return $this->suspended ? null : ['加盟店管理画面を開く', Portal::Merchant->route('login')];
    }
}
