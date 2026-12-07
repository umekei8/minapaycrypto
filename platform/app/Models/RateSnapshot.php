<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RateSnapshot extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['rate_jpy' => 'decimal:10', 'fetched_at' => 'datetime'];
}
