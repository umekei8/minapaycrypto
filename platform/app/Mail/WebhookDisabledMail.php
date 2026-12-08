<?php

namespace App\Mail;

use App\Models\WebhookEndpoint;

/** To the merchant's owners: a webhook endpoint kept failing for 5 days and was stopped. */
class WebhookDisabledMail extends SystemMail
{
    public function __construct(public WebhookEndpoint $endpoint, public string $name) {}

    protected function subjectLine(): string
    {
        return '【みなペイ Crypto】Webhook の送信を停止しました';
    }

    protected function greeting(): string
    {
        return $this->name.' 様';
    }

    protected function intro(): array
    {
        return ['登録されている Webhook の送信先が5日間続けて応答しなかったため、この送信先への通知を停止しました。'];
    }

    protected function rows(): array
    {
        return [
            '送信先' => parse_url($this->endpoint->url, PHP_URL_HOST) ?: '—',
            'モード' => $this->endpoint->livemode ? '本番' : 'テスト',
            '失敗が続いている期間' => $this->endpoint->failing_since?->format('Y-m-d H:i').' から',
        ];
    }

    protected function button(): ?array
    {
        return ['送信ログを確認する', route('merchant.webhooks.show', $this->endpoint)];
    }

    protected function outro(): array
    {
        return ['受け取る側のサーバーを確認のうえ、管理画面で送信先を「有効」に戻してください。停止中の通知は、送信ログから再送できます。',
            '注文の取りこぼしがないか、管理画面の取引一覧もあわせてご確認ください。'];
    }
}
