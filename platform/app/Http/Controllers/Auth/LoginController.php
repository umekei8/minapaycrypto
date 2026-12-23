<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Services\Auth\TrustedBrowsers;
use App\Services\Auth\TwoFactorService;
use App\Support\LoginInput;
use App\Support\Portal;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Step 1 of login (ID + password). On success the user is NOT logged in yet:
 * the pending login is kept in the session until the 2FA code is verified,
 * unless this browser was trusted earlier (merchants and agents only).
 */
class LoginController extends Controller
{
    public const MAX_ATTEMPTS = 5;

    public const LOCK_SECONDS = 900;

    public const PENDING_MINUTES = 15;

    /** bcrypt hash of a random string: compared against when the account does not exist. */
    private const DUMMY_HASH = '$2y$12$C.E.45hPEHntXEQbeMkjuu5ynzva.3duaQgxH1qGOkwbJV9gMOBtG';

    public function __construct(private TwoFactorService $twoFactor, private TrustedBrowsers $browsers) {}

    public function show(Request $request): View|RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        if (Auth::guard($portal->guard())->check()) {
            return redirect($portal->route('dashboard'));
        }

        return view('auth.login', compact('portal'));
    }

    public function login(Request $request): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        // Control characters (NUL etc.) are never part of an ID; MariaDB would ignore them when comparing.
        $data = $request->validate(['login' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'], 'password' => ['required', 'string', 'max:255']],
            ['login.not_regex' => 'ログインID に使えない文字が含まれています。']);
        // Merchant and agent pages share one lock: each page also tries the other portal's password (carry-over),
        // so a lock on one page alone could be sidestepped on the other. Locks also follow the account, whether
        // it was typed as a code or as an e-mail address.
        $key = 'login:'.($portal === Portal::Admin ? 'admin' : 'portal').':'.Str::lower(LoginInput::id($data['login']));
        $ipKey = 'login-ip:'.$request->ip();
        $user = $portal->findUser($data['login']);
        $other = $this->otherPortal($portal);
        $alt = $other?->findUser($data['login']);
        $keys = array_merge([$key], array_map(self::accountKey(...), array_values(array_filter([$user, $alt]))));

        if (collect($keys)->contains(fn ($k) => RateLimiter::tooManyAttempts($k, self::MAX_ATTEMPTS)) || RateLimiter::tooManyAttempts($ipKey, 30)) {
            $this->history($portal, null, $data['login'], null, 'locked', $request);
            $wait = max(RateLimiter::availableIn($ipKey), ...array_map(fn ($k) => RateLimiter::tooManyAttempts($k, self::MAX_ATTEMPTS) ? RateLimiter::availableIn($k) : 0, $keys));
            throw ValidationException::withMessages(['login' => 'ログインに続けて失敗したため、一時的にロックしています。'
                .ceil($wait / 60).'分後にもう一度お試しください。']);
        }

        // Always run one hash check so response time does not reveal whether the account exists.
        $ok = Hash::check($data['password'], $user?->password ?? self::DUMMY_HASH);
        // A phone keyboard may have typed the password in full-width or added a space: try it as meant.
        $plain = LoginInput::password($data['password']);
        if (! $ok && $user && $plain !== $data['password'] && $plain !== '') {
            $ok = Hash::check($plain, $user->password);
        }
        if (! ($user && $ok) && $alt) {
            // The ID and password may be for the other portal (merchant <-> agent): carry the login over there.
            if ($alt->canLogIn() && (Hash::check($data['password'], $alt->password) || ($plain !== '' && $plain !== $data['password'] && Hash::check($plain, $alt->password)))) {
                RateLimiter::clear($key);
                RateLimiter::clear(self::accountKey($alt));
                $token = Str::random(48);
                Cache::put('login-carry:'.hash('sha256', $token), ['portal' => $other->value, 'id' => $alt->getKey()], 60);

                return redirect()->away($other->route('login.continue', ['token' => $token]));
            }
        }
        if (! $user || ! $ok || ! $user->canLogIn()) {
            foreach ([...$keys, $ipKey] as $k) {
                RateLimiter::hit($k, self::LOCK_SECONDS);
            }
            $this->history($portal, $user, $data['login'], null, 'failed', $request);
            throw ValidationException::withMessages(['login' => $user && $ok ? 'このアカウントは現在停止中のため、ログインできません。運営にお問い合わせください。' : 'ログインID またはパスワードが違います。']);
        }
        RateLimiter::clear($key);
        RateLimiter::clear(self::accountKey($user));

        return $this->proceed($request, $user, $portal);
    }

    /** The other portal's side of a carry-over: the password was checked there, the second step happens here. */
    public function carryOver(Request $request, string $token): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $data = Cache::pull('login-carry:'.hash('sha256', $token));
        $user = $data && $data['portal'] === $portal->value ? $portal->model()::find($data['id']) : null;
        if (! $user || ! $user->canLogIn()) {
            return redirect($portal->route('login'))->withErrors(['login' => '時間が経過したため、もう一度ログインしてください。']);
        }

        return $this->proceed($request, $user, $portal)
            ->with('status', '入力されたID・パスワードは'.$portal->label().'のものでした。'.$portal->label().'にログインします。');
    }

    /** Lock key of one account, however its ID was typed. */
    private static function accountKey(User $user): string
    {
        return 'login-account:'.$user->portal()->value.':'.$user->getKey();
    }

    private function otherPortal(Portal $portal): ?Portal
    {
        return match ($portal) {
            Portal::Merchant => Portal::Agent,
            Portal::Agent => Portal::Merchant,
            default => null,
        };
    }

    /** After the password: straight in, or on to the second step. */
    private function proceed(Request $request, User $user, Portal $portal): RedirectResponse
    {
        if ($user->twoFactorOff()) {
            return $this->complete($request, $user, 'password');
        }
        if ($this->browsers->isTrusted($user, $request)) {
            return $this->complete($request, $user, 'trusted');
        }

        $request->session()->put('login.pending', ['portal' => $portal->value, 'id' => $user->getKey(), 'at' => now()->timestamp]);
        if (! $user->usesTotp()) {
            $this->twoFactor->sendEmailCode($user);
        }

        return redirect($portal->route('two-factor'));
    }

    /** Final step shared with the 2FA controller. */
    public function complete(Request $request, User $user, string $method, bool $trustBrowser = false): RedirectResponse
    {
        $portal = $user->portal();
        $request->session()->forget(['login.pending', 'admin_view']);
        Auth::guard($portal->guard())->login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        if ($trustBrowser) {
            $this->browsers->remember($user, $request);
        }
        $this->history($portal, $user, $user->email, $method, 'success', $request);

        // A page remembered before login is followed only when it belongs to this portal: opening an agent page
        // and then logging in as a merchant must not land on the agent login again.
        $home = $portal->route('dashboard');
        $intended = $request->session()->pull('url.intended');

        return redirect()->to(is_string($intended) && self::within($intended, $home) ? $intended : $home);
    }

    /** Whether $url is $home itself or a page under it, on the same scheme and host. */
    private static function within(string $url, string $home): bool
    {
        $u = parse_url($url);
        $h = parse_url($home);
        if (! $u || ! $h || ($u['scheme'] ?? null) !== ($h['scheme'] ?? null) || ($u['host'] ?? null) !== ($h['host'] ?? null)
            || ($u['port'] ?? null) !== ($h['port'] ?? null) || isset($u['user']) || isset($u['pass'])) {
            return false;
        }
        $base = rtrim($h['path'] ?? '', '/');
        $path = $u['path'] ?? '/';

        return $base === '' || $path === $base || str_starts_with($path, $base.'/');
    }

    public function logout(Request $request): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        Auth::guard($portal->guard())->logout();
        // Other portals' logins in the same browser stay; only the session id and CSRF token change.
        $request->session()->migrate(true);
        $request->session()->regenerateToken();

        return redirect($portal->route('login'))->with('status', 'ログアウトしました。');
    }

    public static function history(Portal $portal, ?User $user, ?string $login, ?string $method, string $result, Request $request): void
    {
        LoginHistory::create([
            'user_type' => $portal->value, 'user_id' => $user?->getKey(), 'email' => Str::limit((string) $login, 250, ''),
            'method' => $method, 'result' => $result, 'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);
    }
}
