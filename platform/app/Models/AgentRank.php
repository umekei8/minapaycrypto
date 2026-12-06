<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AgentRank extends Model
{
    protected $guarded = [];

    public function terms(): HasMany
    {
        return $this->hasMany(AgentRankTerm::class);
    }

    public function termsOn($date = null): ?AgentRankTerm
    {
        return $this->terms()->inForceOn($date)->first();
    }
}
