<?php

namespace App\Mail;

use App\Models\MerchantChangeRequest;

/** Tells the merchant that its change request was approved (and applied) or rejected. */
class ChangeRequestMail extends SystemMail
{
    public const LABEL = '加盟店情報の変更申請の結果';

    public const RECIPIENT = '加盟店';

    public function __construct(public MerchantChangeRequest $change) {}

    public static function texts(): array
    {
        return [
            'approved' => ['label' => '承認', 'subject' => '【みなペイ Crypto】加盟店情報の変更申請を承認しました',
                'intro' => ['加盟店情報の変更申請を承認し、登録内容に反映しました。'], 'outro' => []],
            'rejected' => ['label' => '承認できず', 'subject' => '【みなペイ Crypto】加盟店情報の変更申請を承認できませんでした',
                'intro' => ['加盟店情報の変更申請を確認しましたが、承認できませんでした。内容をご確認のうえ、必要であれば改めて申請してください。'], 'outro' => []],
        ];
    }

    public static function placeholders(): array
    {
        return ['店舗名' => '加盟店の店舗名', '加盟店コード' => '例：M-0001'];
    }

    public function variant(): string
    {
        return $this->change->status === 'approved' ? 'approved' : 'rejected';
    }

    protected function vars(): array
    {
        return ['店舗名' => $this->change->merchant->store_name, '加盟店コード' => $this->change->merchant->code];
    }

    protected function greeting(): string
    {
        return $this->change->merchant->store_name.' 御中';
    }

    protected function rows(): array
    {
        $rows = ['加盟店コード' => $this->change->merchant->code, '申請日時' => $this->change->created_at->format('Y-m-d H:i'), '項目' => $this->change->summary()];
        if ($this->change->comment) {
            $rows['運営からのコメント'] = $this->change->comment;
        }

        return $rows;
    }

    protected function button(): ?array
    {
        return ['加盟店情報を開く', route('merchant.profile')];
    }
}
