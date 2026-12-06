<?php

namespace App\Models\Concerns;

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

    public function portal(): Portal
    {
        return Portal::from(static::USER_TYPE);
    }

    public function twoFactor(): TwoFactorSetting
    {
        return TwoFactorSetting::firstOrNew(['user_type' => static::USER_TYPE, 'user_id' => $this->getKey()], ['method' => 'email']);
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
            default => [$this->name, 'Admin ／ '.$this->role],
        };
    }
}
