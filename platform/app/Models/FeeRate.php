<?php

namespace App\Models;

use App\Models\Concerns\EffectiveDated;
use Illuminate\Database\Eloquent\Model;

class FeeRate extends Model
{
    use EffectiveDated;

    protected $guarded = [];

    protected $casts = ['effective_from' => 'date', 'rate' => 'decimal:6'];
}
