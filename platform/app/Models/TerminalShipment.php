<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TerminalShipment extends Model
{
    public const STATUS = ['requested' => ['出荷待ち', 'w'], 'shipped' => ['発送済', 'ok'], 'canceled' => ['キャンセル', '']];

    /** Days from the instruction to the shipping due date. */
    public const DUE_DAYS = 7;

    protected $guarded = [];

    protected $casts = ['ship_to' => 'array', 'due_on' => 'date', 'shipped_on' => 'date', 'notified_at' => 'datetime', 'canceled_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function terminals(): HasMany
    {
        return $this->hasMany(Terminal::class);
    }

    public function scopeOverdue(Builder $q): void
    {
        $q->where('status', 'requested')->where('due_on', '<', today());
    }

    public function isOverdue(): bool
    {
        return $this->status === 'requested' && $this->due_on->lt(today());
    }

    public function badge(): string
    {
        if ($this->isOverdue()) {
            return '<span class="b r">期限超過</span>';
        }
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }

    /** The settlement that paid the terminal reward for this shipment (null until confirmed). */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(AgentSettlement::class, 'agent_settlement_id');
    }

    /**
     * Next S-0001… Call inside a transaction: the latest row is locked, so concurrent instructions (for any merchant)
     * wait for each other; the unique index on number is the last guard (Shipments::request retries).
     */
    public static function nextNumber(): string
    {
        static::lockForUpdate()->orderByDesc('id')->value('id');
        // The highest number in use (longest first, so S-10000 sorts after S-9999), not only the latest row's.
        $last = static::orderByRaw('length(number) desc')->orderByDesc('number')->value('number');

        return sprintf('S-%04d', $last ? (int) substr($last, 2) + 1 : 1);
    }
}
