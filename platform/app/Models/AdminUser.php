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

    /** Roles and what they may do (agreed in the screen mockup). */
    public const ROLES = [
        'super' => ['スーパー管理者', 'すべて（担当者・システム設定を含む）'],
        'admin' => ['管理者', 'システム設定以外すべて'],
        'reviewer' => ['審査担当', '加盟店・代理店の審査、変更申請'],
        'accounting' => ['経理担当', '利用料請求・入金消込・報酬支払・レート確定'],
        'viewer' => ['閲覧のみ', '閲覧とCSV出力のみ'],
    ];

    public function roleLabel(): string
    {
        return self::ROLES[$this->role][0] ?? $this->role;
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }
}
