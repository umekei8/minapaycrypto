<?php

namespace App\Support;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentUser;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\Setting;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;

/**
 * The three logged-in portals. Each has its own guard, user table, URL prefix
 * and route-name prefix ("admin.", "merchant.", "agent.").
 */
enum Portal: string
{
    case Admin = 'admin';
    case Merchant = 'merchant';
    case Agent = 'agent';

    public function guard(): string
    {
        return $this->value;
    }

    /** @return class-string<User> */
    public function model(): string
    {
        return match ($this) {
            self::Admin => AdminUser::class,
            self::Merchant => MerchantUser::class,
            self::Agent => AgentUser::class,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin 管理画面',
            self::Merchant => '加盟店管理画面',
            self::Agent => '代理店管理画面',
        };
    }

    /** Label of the login identifier field. Merchants and agents may also use their code. */
    public function loginLabel(): string
    {
        return match ($this) {
            self::Admin => 'メールアドレス',
            self::Merchant => '加盟店コード または メールアドレス',
            self::Agent => '代理店コード または メールアドレス',
        };
    }

    public function passwordBroker(): string
    {
        return $this->value.'_users';
    }

    public function route(string $name, mixed $params = []): string
    {
        return route($this->value.'.'.$name, $params);
    }

    /** Days a verified browser may skip the 2FA code. 0 = never (admins). */
    public function trustedBrowserDays(): int
    {
        if ($this === self::Admin) {
            return 0; // fixed rule: admins always enter a code
        }
        $days = Setting::get('trusted_browser_days', []);

        return (int) ($days[$this->value] ?? 30);
    }

    public static function fromRequest(Request $request): self
    {
        return self::from($request->route('portal') ?? explode('.', (string) $request->route()?->getName())[0]);
    }

    /** Finds a user by e-mail, or by merchant/agent code (resolves to that account's owner user). */
    public function findUser(string $login): ?User
    {
        $login = trim($login);
        $model = $this->model();
        if (str_contains($login, '@')) {
            return $model::where('email', mb_strtolower($login))->first();
        }
        if ($this === self::Admin) {
            return null;
        }
        $fk = $this->value.'_id';
        $ownerClass = $this === self::Merchant ? Merchant::class : Agent::class;
        $owner = $ownerClass::where('code', strtoupper($login))->first();

        return $owner ? $model::where($fk, $owner->id)->where('role', 'owner')->orderBy('id')->first() : null;
    }
}
