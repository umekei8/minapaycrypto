<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Auth\TrustedBrowsers;
use App\Services\Auth\TwoFactorService;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function request(Request $request): View
    {
        return view('auth.forgot', ['portal' => Portal::fromRequest($request)]);
    }

    public function email(Request $request): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        // Same answer whether or not the address exists, so accounts cannot be probed.
        Password::broker($portal->passwordBroker())->sendResetLink(['email' => mb_strtolower($data['email'])]);

        return back()->with('status', 'ご登録のメールアドレスであれば、パスワード再設定のご案内を送りました。メールをご確認ください。');
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset', ['portal' => Portal::fromRequest($request), 'token' => $token, 'email' => (string) $request->query('email'), 'invite' => $request->boolean('invite')]);
    }

    public function update(Request $request, TrustedBrowsers $browsers, TwoFactorService $twoFactor): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $data = $request->validate([
            'token' => ['required'], 'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)->letters()->numbers()],
        ]);
        $invite = $request->boolean('invite');
        $status = Password::broker($portal->passwordBroker($invite))->reset(
            ['email' => mb_strtolower($data['email']), 'token' => $data['token'], 'password' => $data['password'], 'password_confirmation' => $request->input('password_confirmation')],
            function ($user, string $password) use ($browsers, $twoFactor, $invite) {
                $user->forceFill(['password' => $password, 'remember_token' => null])->save();
                $browsers->forgetAll($user);
                AuditLog::record($invite ? 'password.initial_set' : 'password.reset', $user, $user);
                $twoFactor->notify($user, $invite ? 'パスワードの初回設定' : 'パスワードの再設定');
            }
        );
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'リンクの有効期限が切れているか、正しくありません。もう一度お手続きください。']);
        }

        return redirect($portal->route('login'))->with('status', $invite ? 'パスワードを設定しました。ログインしてください。' : 'パスワードを再設定しました。新しいパスワードでログインしてください。');
    }
}
