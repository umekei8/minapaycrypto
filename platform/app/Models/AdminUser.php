<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class AdminUser extends Authenticatable
{
    use Concerns\PortalUser, Notifiable;

    /** Value stored in polymorphic user_type columns (2FA, login history, audit log). */
    public const USER_TYPE = 'admin';

    protected $guarded = [];

    /** Same defaults as the migration. */
    protected $attributes = ['status' => 'active'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed', 'last_login_at' => 'datetime'];
}
