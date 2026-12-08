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

    protected $casts = ['bank_account' => 'encrypted:array'];

    public const BUSINESS_TYPES = Merchant::BUSINESS_TYPES;

    public const STATUS = ['active' => ['稼働中', 'ok'], 'suspended' => ['停止中', 'r']];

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

    public function users(): HasMany
    {
        return $this->hasMany(AgentUser::class);
    }
}
