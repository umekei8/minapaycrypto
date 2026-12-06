<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class MerchantUser extends Authenticatable
{
    use Notifiable;

    /** Value stored in polymorphic user_type columns (2FA, login history, audit log). */
    public const USER_TYPE = 'merchant';

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed', 'last_login_at' => 'datetime'];

    public function merchant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }
}
