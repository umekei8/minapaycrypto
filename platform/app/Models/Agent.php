<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Agent extends Model
{
    protected $guarded = [];

    /** Same defaults as the migration. */
    protected $attributes = ['status' => 'active'];

    public const BANK_TYPES = ['ordinary' => '普通', 'current' => '当座'];

    protected $casts = ['bank_account' => 'encrypted:array', 'activated_at' => 'datetime'];

    /**
     * activated_at: set when the agent first becomes active (registered active, or started after waiting for the join
     * fee); the monthly fee runs from that month on. Rank history: one row on registration and one per rank change,
     * whatever screen or job made it.
     */
    protected static function booted(): void
    {
        static::saving(function (Agent $agent) {
            if ($agent->status === 'awaiting_fee' && $agent->isDirty('status')) {
                $agent->activated_at = null;
            } elseif ($agent->status === 'active' && ! $agent->activated_at) {
                $agent->activated_at = $agent->exists ? now() : ($agent->created_at ?? now());
            }
        });
        static::created(function (Agent $agent) {
            AgentRankHistory::create(['agent_id' => $agent->id, 'agent_rank_id' => $agent->agent_rank_id, 'from' => $agent->created_at ?? now()]);
        });
        static::updated(function (Agent $agent) {
            if ($agent->wasChanged('agent_rank_id')) {
                AgentRankHistory::create(['agent_id' => $agent->id, 'agent_rank_id' => $agent->agent_rank_id, 'from' => now()]);
            }
        });
    }

    public function rankHistory(): HasMany
    {
        return $this->hasMany(AgentRankHistory::class)->orderBy('from')->orderBy('id');
    }

    /** Whether the agent had started (and so owes the monthly fee) before the given moment. */
    public function activeBefore(\DateTimeInterface $end): bool
    {
        return $this->activated_at !== null && $this->activated_at->lt($end);
    }

    /** "みなと銀行 本店 普通 1234567 カ）リンク" or null. */
    public function bankText(): ?string
    {
        $b = $this->bank_account;

        return $b ? "{$b['bank']} {$b['branch']} ".(self::BANK_TYPES[$b['type']] ?? $b['type'])." {$b['number']} {$b['holder']}" : null;
    }

    public const BUSINESS_TYPES = Merchant::BUSINESS_TYPES;

    public const STATUS = ['active' => ['稼働中', 'ok'], 'awaiting_fee' => ['加盟金入金待ち', 'w'], 'suspended' => ['停止中', 'r']];

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referrer_agent_id');
    }

    /** Next free code: A-001, A-002, … (call inside a transaction). */
    public static function nextCode(): string
    {
        $max = static::where('code', 'like', 'A-%')->lockForUpdate()->pluck('code')->map(fn ($c) => (int) substr($c, 2))->max() ?? 0;

        return sprintf('A-%03d', $max + 1);
    }

    public function badge(): string
    {
        [$l, $c] = self::STATUS[$this->status] ?? [$this->status, ''];

        return '<span class="b '.$c.'">'.e($l).'</span>';
    }

    public function rank(): BelongsTo
    {
        return $this->belongsTo(AgentRank::class, 'agent_rank_id');
    }

    /** The agent's own merchant account (an agent is also a merchant); null for agents registered before that rule. */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function merchants(): HasMany
    {
        return $this->hasMany(Merchant::class);
    }

    public function terminals(): HasMany
    {
        return $this->hasMany(Terminal::class, 'owner_agent_id');
    }

    public function terminalOrders(): HasMany
    {
        return $this->hasMany(TerminalOrder::class);
    }

    public function joinFees(): HasMany
    {
        return $this->hasMany(AgentJoinFee::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(AgentUser::class);
    }
}
