<?php

namespace App\Mail;

use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Services\Merchants\OnlineFees;

/** Mails to a merchant applicant: received, documents requested again, rejected. */
class ApplicationMail extends SystemMail
{
    public const LABEL = '加盟店申込の受付・審査結果';

    public const RECIPIENT = '申込者';

    public function __construct(public MerchantApplication $app, public string $kind, public ?string $url = null) {}

    public static function texts(): array
    {
        return [
            'received' => ['label' => '受付', 'subject' => '【みなペイ Crypto】お申込みを受け付けました（{申込ID}）',
                'intro' => ['みなペイ Crypto 加盟店のお申込みを受け付けました。内容と書類を確認し、審査のうえ結果をメールでお知らせします。'],
                'outro' => ['お心当たりのない場合は、このメールを破棄してください。']],
            'documents' => ['label' => '書類の再提出依頼', 'subject' => '【みなペイ Crypto】書類の再提出のお願い（{申込ID}）',
                'intro' => ['お申込みいただいた書類について、再提出をお願いします。下のボタンのページから、該当する書類をアップロードしてください。'],
                'outro' => ['このページは14日間有効です。期限が切れた場合は、申込IDを添えて {問い合わせ先} までお問い合わせください。']],
            'rejected' => ['label' => '審査の結果（お断り）', 'subject' => '【みなペイ Crypto】お申込みの審査結果について（{申込ID}）',
                'intro' => ['お申込みいただいた件について審査いたしましたが、誠に恐れ入りますが、今回はお申込みをお受けできないこととなりました。'],
                'outro' => ['審査の内容についてのお問い合わせにはお答えできかねます。ご了承ください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['申込ID' => '例：R-1001', '店舗名' => '申込者の店舗名', '代表者名' => '申込者の代表者名', '問い合わせ先' => '運営のサポート用メールアドレス'];
    }

    public function variant(): string
    {
        return in_array($this->kind, ['received', 'documents'], true) ? $this->kind : 'rejected';
    }

    protected function vars(): array
    {
        return ['申込ID' => $this->app->public_id, '店舗名' => $this->app->store_name, '代表者名' => $this->app->representative,
            '問い合わせ先' => config('operator.support_email')];
    }

    protected function greeting(): string
    {
        return $this->app->representative.' 様';
    }

    protected function rows(): array
    {
        $rows = ['申込ID' => $this->app->public_id, '店舗名' => $this->app->store_name];
        if ($this->kind === 'received' && $this->app->usage) {
            [$initial, $monthly] = OnlineFees::priceTexts();
            $rows['ご利用方法'] = (Merchant::USAGES[$this->app->usage] ?? $this->app->usage).'（'.($this->app->usage === 'online'
                ? "初期費用 {$initial}・月額 {$monthly}（税込）。初期費用の請求書は承認時にお送りします"
                : '初期費用 0円・月額 0円。端末代金は別途').'）';
        }
        if ($this->kind === 'documents' && $this->app->decision_reason) {
            $rows['再提出の理由'] = $this->app->decision_reason;
        }

        return $rows;
    }

    protected function button(): ?array
    {
        return $this->kind === 'documents' && $this->url ? ['書類を再提出する', $this->url] : null;
    }
}
