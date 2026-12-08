<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One event to one endpoint, with its retries. Only the response status is kept (never bodies). */
class WebhookDelivery extends Model
{
    /** Minutes to wait after each failed attempt: 16 attempts over about 3 days. */
    public const RETRY_MINUTES = [1, 5, 10, 30, 60, 120, 180, 240, 300, 360, 480, 600, 600, 600, 720];

    public const ERRORS = [
        'timeout' => '時間切れ（10秒）', 'connection' => '接続できません', 'http_status' => '2xx 以外の応答',
        'dns' => 'ホスト名を解決できません', 'blocked_address' => '送信できない宛先（社内・予約アドレス）', 'endpoint_disabled' => 'エンドポイントが無効',
    ];

    protected $guarded = [];

    protected $casts = ['next_attempt_at' => 'datetime', 'locked_until' => 'datetime', 'last_attempt_at' => 'datetime'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(WebhookEvent::class, 'event_id');
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }

    public function badge(): array
    {
        return match ($this->status) {
            'succeeded' => ['ok', '成功'],
            'failed' => ['err', '失敗'],
            default => $this->attempts > 0 ? ['w', '再送待ち'] : ['', '送信待ち'],
        };
    }
}
