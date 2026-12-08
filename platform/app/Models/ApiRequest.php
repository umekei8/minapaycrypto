<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One merchant API call (no bodies: they may hold customer data). */
class ApiRequest extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime', 'livemode' => 'boolean'];
}
