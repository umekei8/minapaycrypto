<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TwoFactorSetting extends Model
{
    protected $guarded = [];

    protected $hidden = ['totp_secret', 'backup_codes'];

    protected $casts = [
        'totp_secret' => 'encrypted',
        'totp_confirmed_at' => 'datetime',
        'backup_codes' => 'array', // bcrypt hashes; each code is removed once used
    ];
}
