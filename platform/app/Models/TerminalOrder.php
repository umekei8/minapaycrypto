<?php

namespace App\Models;

use App\Services\Billing\Numbering;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TerminalOrder extends Model
{
    public const STATUS = ['unpaid' => ['入金待ち', 'w'], 'paid' => ['入金確認済', 'i'], 'preparing' => ['出荷準備中', 'w'],
        'shipped' => ['発送済', 'i'], 'delivered' => ['到着確認済', 'ok'], 'canceled' => ['キャンセル', '']];

    /** Progress shown as steps; canceled orders show none. */
    public const STEPS = ['unpaid', 'paid', 'preparing', 'shipped', 'delivered'];

    public const CARRIERS = ['ヤマト運輸', '佐川急便', '日本郵便', '西濃運輸', 'その他'];

    protected $guarded = [];

    protected $casts = ['lines' => 'array', 'taxes' => 'array', 'ship_to' => 'array', 'issuer' => 'array', 'issued_on' => 'date',
        'due_on' => 'date', 'paid_on' => 'date', 'shipped_at' => 'datetime', 'delivered_at' => 'datetime', 'canceled_at' => 'datetime',
        'refunded_on' => 'date', 'reminders' => 'array'];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function terminals(): HasMany
    {
        return $this->hasMany(Terminal::class);
    }

    public function invoiceNumber(): string
    {
        return 'OI-'.substr($this->number, 2);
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
        return sprintf('O-%04d', Numbering::next('terminal_orders', fn () => (int) substr((string) static::orderByDesc('id')->value('number'), 2)));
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
