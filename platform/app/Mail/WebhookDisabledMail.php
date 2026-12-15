<?php

namespace App\Mail;

use App\Models\WebhookEndpoint;

/** To the merchant's owners: a webhook endpoint kept failing for 5 days and was stopped. */
class WebhookDisabledMail extends SystemMail
{
    public const LABEL = 'Webhook の送信停止';

    public const RECIPIENT = '加盟店';

    public function __construct(public WebhookEndpoint $endpoint, public string $name) {}

    public static function texts(): array
    {
        return [
            'default' => ['label' => '送信停止', 'subject' => '【みなペイ Crypto】Webhook の送信を停止しました',
                'intro' => ['登録されている Webhook の送信先が5日間続けて応答しなかったため、この送信先への通知を停止しました。'],
                'outro' => ['受け取る側のサーバーを確認のうえ、管理画面で送信先を「有効」に戻してください。停止中の通知は、送信ログから再送できます。',
                    '注文の取りこぼしがないか、管理画面の取引一覧もあわせてご確認ください。']],
        ];
    }

    public static function placeholders(): array
    {
        return ['名前' => '受信者の名前', '送信先' => '送信先のホスト名。例：shop.example.com'];
    }

    protected function vars(): array
    {
        return ['名前' => $this->name, '送信先' => parse_url((string) $this->endpoint->url, PHP_URL_HOST) ?: '—'];
    }

    protected function greeting(): string
    {
        return $this->name.' 様';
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
}
