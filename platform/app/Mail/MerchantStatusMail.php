<?php

namespace App\Mail;

use App\Models\Merchant;
use App\Support\Portal;

/** Tells a merchant that its account was suspended, resumed or terminated (by the operator or the nonpayment rule). */
class MerchantStatusMail extends SystemMail
{
    public const LABEL = '加盟店の利用停止・再開・解約';

    public const RECIPIENT = '加盟店';

    /** $suspended: true (停止), false (再開) or 'terminated' (強制解約). */
    public function __construct(public Merchant $merchant, public bool|string $suspended, public string $reason) {}

    public static function texts(): array
    {
        return [
            'suspended' => ['label' => '停止', 'subject' => '【みなペイ Crypto】ご利用を停止しました',
                'intro' => ['加盟店アカウントのご利用を停止しました。停止中は、加盟店管理画面へのログインと、決済端末・オンラインでの決済ができません。'],
                'outro' => ['ご不明な点は、運営までお問い合わせください。']],
            'resumed' => ['label' => '再開', 'subject' => '【みなペイ Crypto】ご利用を再開しました',
                'intro' => ['加盟店アカウントのご利用を再開しました。加盟店管理画面へのログインと決済が、これまでどおりご利用いただけます。'],
                'outro' => ['ご不明な点は、運営までお問い合わせください。']],
            'terminated' => ['label' => '強制解約', 'subject' => '【みなペイ Crypto】ご契約を解約しました',
                'intro' => ['利用料の未納が3か月続いたため、加盟店契約を解約しました。加盟店管理画面へのログインと、決済端末・オンラインでの決済はできません。',
                    '未納の利用料は、引き続きお支払いいただく必要があります。'],
                'outro' => ['ご不明な点は、運営までお問い合わせください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['店舗名' => '加盟店の店舗名', '加盟店コード' => '例：M-0001'];
    }

    public function variant(): string
    {
        return is_string($this->suspended) ? $this->suspended : ($this->suspended ? 'suspended' : 'resumed');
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
        return $this->variant() === 'resumed' ? ['加盟店管理画面を開く', Portal::Merchant->route('login')] : null;
    }
}
