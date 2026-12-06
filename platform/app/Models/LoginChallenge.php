<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A one-time e-mail code for the second login step. */
class LoginChallenge extends Model
{
    protected $guarded = [];

    protected $casts = ['expires_at' => 'datetime', 'consumed_at' => 'datetime'];
}
