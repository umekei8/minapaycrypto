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

    public function rank(): BelongsTo
    {
        return $this->belongsTo(AgentRank::class, 'agent_rank_id');
    }

    public function merchants(): HasMany
    {
        return $this->hasMany(Merchant::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(AgentUser::class);
    }
}
