<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 代理店加盟金の請求書 (see App\Services\Agents\JoinFees). */
class AgentJoinFee extends Model
{
    public const STATUS = ['unpaid' => ['未入金', 'w'], 'paid' => ['入金済', 'ok'], 'void' => ['取消', '']];

    protected $guarded = [];

    protected $casts = ['rank' => 'array', 'issuer' => 'array', 'issued_on' => 'date', 'due_on' => 'date', 'paid_on' => 'date',
        'mailed_at' => 'datetime', 'tax_rate' => 'decimal:4', 'referral_rate' => 'decimal:6'];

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

    public function isOverdue(): bool
    {
        return $this->status === 'unpaid' && $this->due_on->lt(today());
    }

    public function badge(): string
    {
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];
        if ($this->isOverdue()) {
            [$l, $c] = ['期限超過', 'r'];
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
