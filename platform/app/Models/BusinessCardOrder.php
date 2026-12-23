<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A business card order (名刺発注) by an agent; see App\Services\BusinessCards\BusinessCardOrders. */
class BusinessCardOrder extends Model
{
    public const STATUS = ['unpaid' => ['入金待ち', 'w'], 'paid' => ['入金確認済', 'i'], 'producing' => ['手配中', 'w'],
        'shipped' => ['発送済', 'ok'], 'canceled' => ['キャンセル', '']];

    /** Progress shown as steps; canceled orders show none. */
    public const STEPS = ['unpaid', 'paid', 'producing', 'shipped'];

    /** Card content fields => label. */
    public const CARD_FIELDS = ['name_ja' => '名前（日本語）', 'name_en' => '名前（英語）', 'email' => 'メール', 'company_ja' => '会社名（日本語）',
        'company_en' => '会社名（英語）', 'postal' => '郵便番号', 'address_ja' => '住所（日本語）', 'address_en' => '住所（英語）'];

    protected $guarded = [];

    protected $casts = ['card' => 'array', 'ship_to' => 'array', 'payee' => 'array', 'due_on' => 'date', 'paid_on' => 'date',
        'producing_at' => 'datetime', 'shipped_at' => 'datetime', 'canceled_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /** The number as agents put it before their name on the bank transfer (no hyphen). */
    public function transferRef(): string
    {
        return str_replace('-', '', $this->number);
    }

    public function isOverdue(): bool
    {
        return $this->status === 'unpaid' && $this->due_on->lt(today());
    }

    public function badge(): string
    {
        if ($this->isOverdue()) {
            return '<span class="b r">支払期限超過</span>';
        }
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }

    public static function nextNumber(): string
    {
        $last = static::orderByDesc('id')->value('number');

        return sprintf('BC-%04d', $last ? (int) substr($last, 3) + 1 : 1);
    }
}
