<?php

namespace App\Models;

use App\Services\Billing\Numbering;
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
        'producing_at' => 'datetime', 'shipped_at' => 'datetime', 'canceled_at' => 'datetime',
        'refunded_on' => 'date', 'reminders' => 'array'];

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

    /** The next order number; call inside the transaction that creates the order (see Billing\Numbering). */
    public static function nextNumber(): string
    {
        return sprintf('BC-%04d', Numbering::next('business_card_orders', fn () => (int) substr((string) static::orderByDesc('id')->value('number'), 3)));
    }

    /** Refund owed after a cancellation of a paid order: 要返金 until the operator records it as refunded. */
    public const REFUND = ['pending' => ['要返金', 'r'], 'refunded' => ['返金済', 'ok']];

    public function refundBadge(): string
    {
        if (! $this->refund_status) {
            return '';
        }
        [$l, $c] = self::REFUND[$this->refund_status] ?? [$this->refund_status, ''];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }

    /** The refund as the agent sees it, or null. */
    public function refundText(): ?string
    {
        return match ($this->refund_status) {
            'pending' => '返金手続き中',
            'refunded' => '返金済（'.$this->refunded_on?->format('Y-m-d').'）',
            default => null,
        };
    }
}
