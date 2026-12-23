<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 代理店加盟金の請求書 (see App\Services\Agents\JoinFees). */
class AgentJoinFee extends Model
{
    public const STATUS = ['unpaid' => ['未入金', 'w'], 'paid' => ['入金済', 'ok'], 'void' => ['取消', '']];

    protected $guarded = [];

    protected $casts = ['rank' => 'array', 'issuer' => 'array', 'issued_on' => 'date', 'due_on' => 'date', 'paid_on' => 'date', 'voided_at' => 'datetime',
        'mailed_at' => 'datetime', 'reminders' => 'array', 'tax_rate' => 'decimal:4', 'referral_rate' => 'decimal:6'];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'referrer_agent_id');
    }

    /** The referrer's settlement that paid the referral reward (null until confirmed). */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(AgentSettlement::class, 'agent_settlement_id');
    }

    public function isOverdue(): bool
    {
        return $this->status === 'unpaid' && $this->due_on->lt(today());
    }

    /** The last reminder went out (due date + 7 days): shown to the operator as 督促中. */
    public function isDunned(): bool
    {
        return $this->status === 'unpaid' && isset(($this->reminders ?? [])['final']);
    }

    public function badge(): string
    {
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];
        if ($this->isOverdue()) {
            [$l, $c] = [$this->isDunned() ? '督促中' : '期限超過', 'r'];
        }

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }

    /** Next JF-0001… (call inside a transaction). */
    public static function nextNumber(): string
    {
        $last = static::lockForUpdate()->orderByDesc('id')->value('number');

        return sprintf('JF-%04d', $last ? ((int) substr($last, 3)) + 1 : 1);
    }
}
