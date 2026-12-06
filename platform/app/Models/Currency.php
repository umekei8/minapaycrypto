<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    protected $guarded = [];

    protected $casts = ['confirmations' => 'array', 'enabled' => 'boolean'];

    /** Required confirmations for a payment mode (speed | normal | security). */
    public function requiredConfirmations(string $mode): int
    {
        return (int) ($this->confirmations[$mode] ?? throw new \InvalidArgumentException("Unknown mode: {$mode}"));
    }
}
