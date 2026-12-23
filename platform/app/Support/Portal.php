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

    /** Dedicated host (production) or null when served under a path prefix (staging, local). */
    public function domain(): ?string
    {
        return config('portals.domains.'.$this->value) ?: null;
    }

    public function pathPrefix(): string
    {
        return $this->domain() ? '' : $this->value;
    }

    public function passwordBroker(bool $invite = false): string
    {
        return $this->value.($invite ? '_invites' : '_users');
    }

    public function route(string $name, mixed $params = []): string
    {
        return route($this->value.'.'.$name, $params);
    }

    /** Portals whose users may turn the second login step off for themselves (owner decision, 2026-12). */
    public function allowsTwoFactorOff(): bool
    {
        return $this === self::Admin || $this === self::Merchant;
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

    /** The portal of the matched route ("merchant.login" -> Merchant), whatever host or path it was served on. */
    public static function fromRequest(Request $request): self
    {
        return self::tryFromRequest($request) ?? self::Merchant;
    }

    public static function tryFromRequest(Request $request): ?self
    {
        return self::tryFrom(explode('.', (string) $request->route()?->getName())[0]);
    }

    /** Finds a user by e-mail, or by merchant/agent code (resolves to that account's owner user). */
    public function findUser(string $login): ?User
    {
        $login = LoginInput::id($login);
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
