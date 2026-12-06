<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class MerchantUser extends Authenticatable
{
    use Concerns\PortalUser, Notifiable;

    /** Value stored in polymorphic user_type columns (2FA, login history, audit log). */
    public const USER_TYPE = 'merchant';

    protected $guarded = [];

    /** Same defaults as the migration. */
    protected $attributes = ['status' => 'active', 'role' => 'owner'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed', 'last_login_at' => 'datetime'];

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }
}
