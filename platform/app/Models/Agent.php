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

    protected $casts = ['bank_account' => 'encrypted:array'];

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
