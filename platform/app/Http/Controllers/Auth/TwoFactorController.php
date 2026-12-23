<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TwoFactorService;
use App\Support\LoginInput;
use App\Support\Portal;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Step 2 of login: e-mail code, authenticator app code or a backup code. */
class TwoFactorController extends Controller
{
    public function __construct(private TwoFactorService $twoFactor) {}

    private function pendingUser(Request $request, Portal $portal): ?User
    {
        $p = $request->session()->get('login.pending');
        if (! $p || $p['portal'] !== $portal->value || now()->timestamp - $p['at'] > LoginController::PENDING_MINUTES * 60) {
            return null;
        }
        $model = $portal->model();

        return $model::find($p['id']);
    }

    public function show(Request $request): View|RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $user = $this->pendingUser($request, $portal);
        if (! $user) {
            return redirect($portal->route('login'))->withErrors(['login' => '時間が経過したため、もう一度ログインしてください。']);
        }
        // Authenticator users see the app prompt unless they asked for an e-mail code.
        $via = $user->usesTotp() && ! $request->session()->get('login.via_email') ? 'totp' : 'email';

        return view('auth.two-factor', [
            'portal' => $portal, 'user' => $user, 'via' => $via,
            'resendWait' => $this->twoFactor->resendWait($user),
            'trustDays' => $portal->trustedBrowserDays(),
            'locked' => $this->twoFactor->isLocked($user) ? (int) ceil($this->twoFactor->lockSecondsLeft($user) / 60) : 0,
        ]);
    }

    public function verify(Request $request, LoginController $login): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $user = $this->pendingUser($request, $portal);
        if (! $user) {
            return redirect($portal->route('login'))->withErrors(['login' => '時間が経過したため、もう一度ログインしてください。']);
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);

        if ($this->twoFactor->isLocked($user)) {
            LoginController::history($portal, $user, $user->email, null, 'locked', $request);
            throw ValidationException::withMessages(['code' => '確認コードを続けて間違えたため、'.ceil($this->twoFactor->lockSecondsLeft($user) / 60).'分間ロックしています。']);
        }
        $method = $this->twoFactor->verify($user, LoginInput::code($data['code']));
        if (! $method) {
            LoginController::history($portal, $user, $user->email, null, 'failed', $request);
            throw ValidationException::withMessages(['code' => '確認コードが正しくないか、有効期限が切れています。']);
        }
        $request->session()->forget('login.via_email');

        return $login->complete($request, $user, $method, $request->boolean('trust_browser') && $portal->trustedBrowserDays() > 0);
    }

    /** Sends (again) an e-mail code. Also the fallback for authenticator users. */
    public function resend(Request $request): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $user = $this->pendingUser($request, $portal);
        if (! $user) {
            return redirect($portal->route('login'));
        }
        $request->session()->put('login.via_email', true);
        $sent = $this->twoFactor->sendEmailCode($user);

        return redirect($portal->route('two-factor'))->with('status', $sent
            ? '確認コードを '.$user->maskedEmail().' に送りました。'
            : 'コードの再送は'.$this->twoFactor->resendWait($user).'秒後にできます。');
    }
}
