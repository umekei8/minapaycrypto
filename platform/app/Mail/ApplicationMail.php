<?php

namespace App\Mail;

use App\Models\MerchantApplication;

/** Mails to a merchant applicant: received, documents requested again, rejected. */
class ApplicationMail extends SystemMail
{
    public function __construct(public MerchantApplication $app, public string $kind, public ?string $url = null) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】'.match ($this->kind) {
            'received' => 'お申込みを受け付けました',
            'documents' => '書類の再提出のお願い',
            default => 'お申込みの審査結果について',
        }.'（'.$this->app->public_id.'）';
    }

    protected function greeting(): string
    {
        return $this->app->representative.' 様';
    }

    protected function intro(): array
    {
        return match ($this->kind) {
            'received' => ['みなペイ Crypto 加盟店のお申込みを受け付けました。内容と書類を確認し、審査のうえ結果をメールでお知らせします。'],
            'documents' => ['お申込みいただいた書類について、再提出をお願いします。下のボタンのページから、該当する書類をアップロードしてください。'],
            default => ['お申込みいただいた件について審査いたしましたが、誠に恐れ入りますが、今回はお申込みをお受けできないこととなりました。'],
        };
    }

    protected function rows(): array
    {
        $rows = ['申込ID' => $this->app->public_id, '店舗名' => $this->app->store_name];
        if ($this->kind === 'documents' && $this->app->decision_reason) {
            $rows['再提出の理由'] = $this->app->decision_reason;
        }

        return $rows;
    }

    protected function button(): ?array
    {
        return $this->kind === 'documents' && $this->url ? ['書類を再提出する', $this->url] : null;
    }

    protected function outro(): array
    {
        return match ($this->kind) {
            'documents' => ['このページは14日間有効です。期限が切れた場合は、申込IDを添えて '.config('operator.support_email').' までお問い合わせください。'],
            'received' => ['お心当たりのない場合は、このメールを破棄してください。'],
            default => ['審査の内容についてのお問い合わせにはお答えできかねます。ご了承ください。'],
        };
    }
}
