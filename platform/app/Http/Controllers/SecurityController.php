<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\LoginHistory;
use App\Services\Auth\TrustedBrowsers;
use App\Services\Auth\TwoFactorService;
use App\Support\LoginInput;
use App\Support\Portal;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * "セキュリティ" screen of every portal: 2FA method, authenticator setup,
 * backup codes, login history and password change. Every change asks for the
 * current password (and the app code when one is set), is audit-logged,
 * e-mailed to the user and revokes trusted browsers.
 */
class SecurityController extends Controller implements HasMiddleware
{
    public function __construct(private TwoFactorService $twoFactor, private TrustedBrowsers $browsers) {}

    /**
     * What a phone keyboard types: the app code with full-width digits, spaces or a dash ("１２３ ４５６"),
     * and a new password in full-width (stored half-width, as the password reset does, so a PC keyboard works too).
     */
    public static function middleware(): array
    {
        return [new Middleware(function (Request $request, Closure $next) {
            if (! $request->isMethod('GET')) {
                if (is_string($code = $request->input('code'))) {
                    $request->merge(['code' => preg_replace('/[\s\-]+/u', '', LoginInput::code($code))]);
                }
                foreach (['password', 'password_confirmation'] as $f) {
                    if (is_string($v = $request->input($f))) {
                        $request->merge([$f => LoginInput::password($v)]);
                    }
                }
            }

            return $next($request);
        })];
    }

    private function user(Request $request)
    {
        return $request->user(Portal::fromRequest($request)->guard());
    }

    public function show(Request $request): View
    {
        $portal = Portal::fromRequest($request);
        $user = $this->user($request);
        $pendingSecret = $request->session()->get('totp.pending');

        return view('security.show', [
            'portal' => $portal, 'user' => $user, 'usesTotp' => $user->usesTotp(), 'off' => $user->twoFactorOff(),
            'pendingSecret' => $pendingSecret,
            'qr' => $pendingSecret ? $this->twoFactor->qrSvg($user, $pendingSecret) : null,
            'backupLeft' => count($user->twoFactor()->backup_codes ?? []),
            'newBackupCodes' => $request->session()->get('backup.codes'),
            'history' => LoginHistory::where('user_type', $portal->value)->where('user_id', $user->getKey())->latest('id')->limit(20)->get(),
        ]);
    }

    /** Re-authentication for sensitive changes: password, plus the app code when the app is in use. */
    private function confirmIdentity(Request $request, bool $needAppCode): void
    {
        $user = $this->user($request);
        // As at login: the password as typed, else as meant (full-width or dashes from a phone keyboard).
        $typed = (string) $request->input('current_password');
        $plain = LoginInput::password($typed);
        if (! Hash::check($typed, $user->password) && ($plain === '' || $plain === $typed || ! Hash::check($plain, $user->password))) {
            throw ValidationException::withMessages(['current_password' => '現在のパスワードが違います。']);
        }
        if ($needAppCode && ! $this->twoFactor->verifyTotp($user->twoFactor(), (string) $request->input('code'))) {
            throw ValidationException::withMessages(['code' => '認証アプリのコードが正しくありません。']);
        }
    }

    public function startTotp(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'string']]);
        $this->confirmIdentity($request, false);
        $request->session()->put('totp.pending', $this->twoFactor->newSecret());

        return redirect(Portal::fromRequest($request)->route('security').'#totp');
    }

    public function confirmTotp(Request $request): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $user = $this->user($request);
        $secret = $request->session()->get('totp.pending');
        $request->validate(['code' => ['required', 'digits:6']]);
        $tf = $user->twoFactor();
        if (! $secret || ! $this->twoFactor->verifyTotp($tf, $request->input('code'), $secret)) {
            throw ValidationException::withMessages(['code' => 'コードが正しくありません。アプリに表示されている最新のコードを入力してください。']);
        }
        $tf->fill(['method' => 'totp', 'totp_secret' => $secret, 'totp_confirmed_at' => now()])->save();
        $request->session()->forget('totp.pending');
        $codes = $this->twoFactor->issueBackupCodes($user);
        $this->browsers->forgetAll($user);
        AuditLog::record('2fa.totp_enabled', $user, $user, ['method' => 'email'], ['method' => 'totp']);
        $this->twoFactor->notify($user, '2段階認証を認証アプリに切り替え');

        return redirect($portal->route('security').'#backup')->with('backup.codes', $codes)
            ->with('status', '認証アプリを有効にしました。バックアップコードを必ず保存してください。');
    }

    public function disableTotp(Request $request): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $user = $this->user($request);
        $request->validate(['current_password' => ['required', 'string'], 'code' => ['required', 'digits:6']]);
        $this->confirmIdentity($request, true);
        $user->twoFactor()->fill(['method' => 'email', 'totp_secret' => null, 'totp_confirmed_at' => null, 'totp_last_timestep' => null, 'backup_codes' => null])->save();
        $this->browsers->forgetAll($user);
        AuditLog::record('2fa.totp_disabled', $user, $user, ['method' => 'totp'], ['method' => 'email']);
        $this->twoFactor->notify($user, '2段階認証をメールに戻す');

        return redirect($portal->route('security'))->with('status', '2段階認証の方法をメールに戻しました。');
    }

    /** Turns the second login step off (admin and merchant portals): password (and app code) required. */
    public function turnOff(Request $request): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $user = $this->user($request);
        abort_unless($portal->allowsTwoFactorOff(), 404);
        $usesTotp = $user->usesTotp();
        $request->validate(['current_password' => ['required', 'string'], 'code' => [$usesTotp ? 'required' : 'nullable', 'digits:6']]);
        $this->confirmIdentity($request, $usesTotp);
        $before = $user->twoFactor()->method;
        $user->twoFactor()->fill(['method' => 'off', 'totp_secret' => null, 'totp_confirmed_at' => null, 'totp_last_timestep' => null, 'backup_codes' => null])->save();
        $this->browsers->forgetAll($user);
        AuditLog::record('2fa.turned_off', $user, $user, ['method' => $before], ['method' => 'off']);
        $this->twoFactor->notify($user, '2段階認証をオフ（パスワードだけでログイン）');

        return redirect($portal->route('security'))->with('status', '2段階認証をオフにしました。次回からパスワードだけでログインします。');
    }

    /** Back on: the e-mail code from the next login. */
    public function turnOn(Request $request): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $user = $this->user($request);
        $request->validate(['current_password' => ['required', 'string']]);
        $this->confirmIdentity($request, false);
        $user->twoFactor()->fill(['method' => 'email'])->save();
        AuditLog::record('2fa.turned_on', $user, $user, ['method' => 'off'], ['method' => 'email']);
        $this->twoFactor->notify($user, '2段階認証をオン（メールのコード）');

        return redirect($portal->route('security'))->with('status', '2段階認証をオンにしました。次回からメールの確認コードでログインします。');
    }

    public function regenerateBackupCodes(Request $request): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $user = $this->user($request);
        abort_unless($user->usesTotp(), 404);
        $request->validate(['current_password' => ['required', 'string'], 'code' => ['required', 'digits:6']]);
        $this->confirmIdentity($request, true);
        $codes = $this->twoFactor->issueBackupCodes($user);
        AuditLog::record('2fa.backup_codes_issued', $user, $user);
        $this->twoFactor->notify($user, 'バックアップコードの再発行（以前のコードは無効）');

        return redirect($portal->route('security').'#backup')->with('backup.codes', $codes)
            ->with('status', 'バックアップコードを発行しました。以前のコードは使えなくなりました。');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $user = $this->user($request);
        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)->letters()->numbers()],
        ]);
        $this->confirmIdentity($request, false);
        $user->forceFill(['password' => $request->input('password')])->save();
        $this->browsers->forgetAll($user);
        AuditLog::record('password.changed', $user, $user);
        $this->twoFactor->notify($user, 'パスワードの変更');

        return redirect($portal->route('security'))->with('status', 'パスワードを変更しました。');
    }
}
