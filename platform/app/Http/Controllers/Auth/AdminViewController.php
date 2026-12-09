<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * 加盟店画面を確認: an operator opens the merchant portal as the merchant's owner, read only
 * (AdminViewReadOnly blocks every change), for at most MINUTES. Handed over with a one-time token
 * because the portals may be on different hosts. Not recorded as the merchant's login; audit-logged
 * on the admin side.
 */
class AdminViewController extends Controller
{
    public const MINUTES = 30;

    /** Admin side: issue the token and go to the merchant portal. */
    public function open(Request $request, Merchant $merchant): RedirectResponse
    {
        $owner = $merchant->users()->where('role', 'owner')->orderBy('id')->first();
        if (! $owner || ! $owner->canLogIn()) {
            return back()->withErrors(['view' => 'この加盟店の画面は表示できません（オーナーのユーザーがいないか、利用停止中です）。']);
        }
        $token = Str::random(48);
        Cache::put('admin-view:'.hash('sha256', $token), ['admin_id' => $request->user('admin')->id, 'merchant_user_id' => $owner->id], 60);
        AuditLog::record('merchant.viewed_as', $request->user('admin'), $merchant);

        return redirect()->away(Portal::Merchant->route('view-as', ['token' => $token]));
    }

    /** Merchant side: take the token and start the read-only session. */
    public function start(Request $request, string $token): RedirectResponse
    {
        $data = Cache::pull('admin-view:'.hash('sha256', $token));
        $admin = $data ? AdminUser::find($data['admin_id']) : null;
        $user = $data ? MerchantUser::find($data['merchant_user_id']) : null;
        if (! $admin || ! $admin->canLogIn() || ! $user || ! $user->canLogIn()) {
            return redirect(Portal::Merchant->route('login'))->withErrors(['email' => 'リンクの有効期限が切れました。管理画面の加盟店詳細から、もう一度開いてください。']);
        }
        Auth::guard('merchant')->login($user);
        $request->session()->regenerate();
        $request->session()->put('admin_view', ['admin_id' => $admin->id, 'admin_name' => $admin->name, 'merchant_id' => $user->merchant_id,
            'until' => now()->addMinutes(self::MINUTES)->timestamp]);

        return redirect()->route('merchant.dashboard');
    }

    /** Merchant side: end the view and go back to the merchant in the admin portal. */
    public function end(Request $request): RedirectResponse
    {
        $merchantId = $request->session()->get('admin_view.merchant_id');
        self::close($request);

        return redirect()->away($merchantId ? Portal::Admin->route('merchants.show', $merchantId) : Portal::Admin->route('dashboard'));
    }

    public static function close(Request $request): void
    {
        Auth::guard('merchant')->logout();
        $request->session()->forget('admin_view');
        $request->session()->migrate(true);
        $request->session()->regenerateToken();
    }
}
