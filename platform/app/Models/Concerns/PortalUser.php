<?php

namespace App\Models\Concerns;

use App\Models\Agent;
use App\Models\Merchant;
use App\Models\TwoFactorSetting;
use App\Notifications\ResetPasswordNotification;
use App\Support\Portal;

/** Shared behaviour of admin, merchant and agent users. */
trait PortalUser
{
    /** E-mail addresses are stored lower-case so lookups are case-insensitive on every database. */
    public function setEmailAttribute(string $value): void
    {
        $this->attributes['email'] = mb_strtolower(trim($value));
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($this->portal(), $token));
    }

    /**
     * The user and the business they belong to must both be active. A suspended
     * merchant or agent cannot log in at all (decided 2026-12).
     */
    public function canLogIn(): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        // Read fresh from the database: a suspension must apply from the very next request.
        return match (static::USER_TYPE) {
            'merchant' => Merchant::whereKey($this->merchant_id)->value('status') === 'active',
            'agent' => Agent::whereKey($this->agent_id)->value('status') === 'active',
            default => true,
        };
    }

    public function portal(): Portal
    {
        return Portal::from(static::USER_TYPE);
    }

    public function twoFactor(): TwoFactorSetting
    {
        return TwoFactorSetting::firstOrNew(['user_type' => static::USER_TYPE, 'user_id' => $this->getKey()], ['method' => 'email']);
    }

    /** The user turned the second login step off (only where the portal allows it). */
    public function twoFactorOff(): bool
    {
        return $this->portal()->allowsTwoFactorOff()
            && TwoFactorSetting::where('user_type', static::USER_TYPE)->where('user_id', $this->getKey())->value('method') === 'off';
    }

    public function usesTotp(): bool
    {
        $tf = TwoFactorSetting::where('user_type', static::USER_TYPE)->where('user_id', $this->getKey())->first();

        return $tf !== null && $tf->method === 'totp' && $tf->totp_confirmed_at !== null;
    }

    public function maskedEmail(): string
    {
        return preg_replace('/^(.).*@/u', '$1***@', $this->email);
    }

    /** Short display line for the side menu, e.g. "喫茶みなと" / "M-0001 ／ 加盟店". */
    public function menuIdentity(): array
    {
        return match (static::USER_TYPE) {
            'merchant' => [$this->merchant->store_name, $this->merchant->code.' ／ '.$this->name],
            'agent' => [$this->agent->company, $this->agent->code.' ／ '.$this->name],
            default => [$this->name, 'Admin ／ '.$this->roleLabel()],
        };
    }
}
