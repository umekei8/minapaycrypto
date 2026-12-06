<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrustedBrowser extends Model
{
    protected $guarded = [];

    protected $casts = ['expires_at' => 'datetime'];
}
