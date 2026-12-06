<?php

namespace App\Models;

use App\Models\Concerns\EffectiveDated;
use Illuminate\Database\Eloquent\Model;

class AgentRankTerm extends Model
{
    use EffectiveDated;

    protected $guarded = [];

    protected $casts = ['effective_from' => 'date', 'continuing_rate' => 'decimal:6', 'referral_rate' => 'decimal:6'];
}
