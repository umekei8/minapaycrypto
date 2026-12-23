<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Terminal extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'stock'];

    protected $casts = ['activated_at' => 'datetime', 'last_heartbeat_at' => 'datetime', 'last_status' => 'array'];

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'owner_agent_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TerminalOrder::class, 'terminal_order_id');
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(TerminalShipment::class, 'terminal_shipment_id');
    }

    /**
     * Terminals that can be shipped to a merchant: delivered to the agent (or, with null,
     * in the operator's stock) and not yet sent anywhere.
     */
    public function scopeInStock($q, ?int $agentId): void
    {
        $q->where('status', 'stock')->whereNull('merchant_id')->whereNull('terminal_shipment_id');
        if ($agentId) {
            $q->where('owner_agent_id', $agentId)->whereHas('order', fn ($o) => $o->where('status', 'delivered'));
        } else {
            $q->whereNull('owner_agent_id');
        }
    }

    public const STATUS = ['stock' => ['在庫', ''], 'shipped' => ['出荷済', 'i'], 'active' => ['稼働中', 'ok'], 'stopped' => ['停止中', 'r'], 'retired' => ['廃棄', '']];

    public function statusBadge(): string
    {
        [$label, $class] = self::STATUS[$this->status] ?? [$this->status, ''];

        return '<span class="b '.$class.'">'.e($label).'</span>';
    }

    /** Stops the terminal at once: its tokens are revoked, so its next request fails. */
    public function stop(?string $reason = null): void
    {
        $this->forceFill(['status' => 'stopped', 'stop_reason' => $reason])->save();
        TerminalToken::where('terminal_id', $this->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    /** Next free number: T-00001, T-00002, … */
    public static function nextDeviceNo(): string
    {
        $last = static::where('device_no', 'like', 'T-%')->orderByDesc('device_no')->value('device_no');

        return sprintf('T-%05d', $last ? (int) substr($last, 2) + 1 : 1);
    }

    /**
     * A serial that differs from a registered one only in upper / lower case ("abc123" vs "ABC123"): the same
     * unit typed twice. The stored serial keeps its case, as the terminal reports it when it is activated.
     */
    public static function serialClash(string $serial, ?int $ignoreId = null, ?int $orderId = null): bool
    {
        return static::whereRaw('lower(serial) = ?', [mb_strtolower($serial)])->where('serial', '!=', $serial)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->when($orderId, fn ($q) => $q->where(fn ($w) => $w->whereNull('terminal_order_id')->orWhere('terminal_order_id', '!=', $orderId)))
            ->exists();
    }
}
