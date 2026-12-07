<?php

namespace App\Services\Auth;

use App\Mail\LoginCodeMail;
use App\Mail\SecurityNoticeMail;
use App\Models\LoginChallenge;
use App\Models\TwoFactorSetting;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Throwable;

/**
 * Second login step: e-mail code (default), authenticator app (TOTP, optional)
 * and one-time backup codes. Rules (agreed in the screen mockup):
 * 6 digits, valid 10 minutes, 5 wrong codes lock for 15 minutes, resend after 60 seconds.
 */
class TwoFactorService
{
    public const CODE_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const LOCK_SECONDS = 900;

    public const RESEND_SECONDS = 60;

    public const BACKUP_CODES = 10;

    public function __construct(private Google2FA $google2fa) {}

    public function lockKey(User $user): string
    {
        return '2fa:'.$user::USER_TYPE.':'.$user->getKey();
    }

    public function isLocked(User $user): bool
    {
        return RateLimiter::tooManyAttempts($this->lockKey($user), self::MAX_ATTEMPTS);
    }

    public function lockSecondsLeft(User $user): int
    {
        return RateLimiter::availableIn($this->lockKey($user));
    }

    /** Seconds until another e-mail code may be sent (0 = now). */
    public function resendWait(User $user): int
    {
        $last = LoginChallenge::where('user_type', $user::USER_TYPE)->where('user_id', $user->getKey())->latest('id')->first();
        if (! $last) {
            return 0;
        }

        return max(0, self::RESEND_SECONDS - (int) $last->created_at->diffInSeconds(now()));
    }

    /** Sends a new e-mail code; earlier unused codes stop working. Returns false while the resend wait applies. */
    public function sendEmailCode(User $user): bool
    {
        if ($this->resendWait($user) > 0) {
            return false;
        }
        LoginChallenge::where('user_type', $user::USER_TYPE)->where('user_id', $user->getKey())
            ->whereNull('consumed_at')->update(['consumed_at' => now()]);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        LoginChallenge::create([
            'user_type' => $user::USER_TYPE, 'user_id' => $user->getKey(), 'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::CODE_MINUTES),
        ]);
        Mail::to($user->email)->send(new LoginCodeMail($user->portal(), $user->name, $code, self::CODE_MINUTES));

        return true;
    }

    /**
     * Checks a code typed on the second step. Returns the method that matched
     * (email, totp, backup) or null. Every wrong answer counts toward the lock.
     */
    public function verify(User $user, string $input): ?string
    {
        if ($this->isLocked($user)) {
            return null;
        }
        $input = trim($input);
        $digits = preg_replace('/\D/', '', $input);
        $method = null;

        if (strlen($digits) === 6 && $digits === preg_replace('/\s/', '', $input)) {
            if ($user->usesTotp() && $this->verifyTotp($user->twoFactor(), $digits)) {
                $method = 'totp';
            } elseif ($this->verifyEmailCode($user, $digits)) {
                $method = 'email';
            }
        } elseif ($this->useBackupCode($user, $input)) {
            $method = 'backup';
        }

        if ($method === null) {
            RateLimiter::hit($this->lockKey($user), self::LOCK_SECONDS);
        } else {
            RateLimiter::clear($this->lockKey($user));
        }

        return $method;
    }

    private function verifyEmailCode(User $user, string $code): bool
    {
        $challenge = LoginChallenge::where('user_type', $user::USER_TYPE)->where('user_id', $user->getKey())
            ->whereNull('consumed_at')->where('expires_at', '>', now())->latest('id')->first();
        if (! $challenge) {
            return false;
        }
        $challenge->increment('attempts');
        if (! Hash::check($code, $challenge->code_hash)) {
            return false;
        }
        $challenge->update(['consumed_at' => now()]);

        return true;
    }

    /** Accepts the current code (±1 step for clock drift) but never the same time step twice. */
    public function verifyTotp(TwoFactorSetting $tf, string $code, ?string $secret = null): bool
    {
        $secret ??= $tf->totp_secret;
        if (! $secret) {
            return false;
        }
        $step = $this->google2fa->verifyKeyNewer($secret, $code, $tf->totp_last_timestep ?? 0, 1);
        if ($step === false) {
            return false;
        }
        if ($tf->exists) {
            $tf->forceFill(['totp_last_timestep' => $step])->save();
        } else {
            $tf->totp_last_timestep = $step;
        }

        return true;
    }

    private function useBackupCode(User $user, string $input): bool
    {
        $tf = $user->twoFactor();
        $normalized = strtolower(preg_replace('/[^0-9a-zA-Z]/', '', $input));
        if (! $tf->exists || ! $tf->backup_codes || strlen($normalized) !== 10) {
            return false;
        }
        $codes = $tf->backup_codes;
        foreach ($codes as $i => $hash) {
            if (Hash::check($normalized, $hash)) {
                unset($codes[$i]);
                $tf->update(['backup_codes' => array_values($codes)]);

                return true;
            }
        }

        return false;
    }

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    public function qrSvg(User $user, string $secret): string
    {
        $issuer = 'MinaPay Crypto';
        $uri = $this->google2fa->getQRCodeUrl($issuer, $user->portal()->label().' '.$user->email, $secret);
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd));

        return $writer->writeString($uri);
    }

    /** Issues fresh backup codes (shown once, stored hashed). Format: xxxxx-xxxxx. */
    public function issueBackupCodes(User $user): array
    {
        $plain = [];
        for ($i = 0; $i < self::BACKUP_CODES; $i++) {
            $plain[] = strtolower(Str::random(5).'-'.Str::random(5));
        }
        $tf = $user->twoFactor();
        $tf->backup_codes = array_map(fn ($c) => Hash::make(str_replace('-', '', $c)), $plain);
        $tf->save();

        return $plain;
    }

    /**
     * The change itself has already been saved; a notice that cannot be sent is
     * logged and must not turn the user's (successful) change into an error page.
     */
    public function notify(User $user, string $event): void
    {
        try {
            Mail::to($user->email)->send(new SecurityNoticeMail($user->portal(), $user->name, $event, request()?->ip(), now()->format('Y-m-d H:i')));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
