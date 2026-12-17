<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\TwoFactorSetting;
use App\Services\Auth\Invitations;
use App\Services\Auth\TrustedBrowsers;
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 担当者管理 (super admins only). Rules:
 * - new staff get an invitation e-mail and set their own password;
 * - nobody changes their own role or status (no self lock-out);
 * - at least one active super admin always remains;
 * - every change is audit-logged; a 2FA reset needs a reason.
 */
class StaffController extends Controller
{
    public function __construct(private Invitations $invitations, private TwoFactorService $twoFactor, private TrustedBrowsers $browsers) {}

    public function index(): View
    {
        $staff = AdminUser::orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")->orderBy('id')->get();
        $totp = TwoFactorSetting::where('user_type', 'admin')->where('method', 'totp')->whereNotNull('totp_confirmed_at')->pluck('user_id')->all();
        $off = TwoFactorSetting::where('user_type', 'admin')->where('method', 'off')->pluck('user_id')->all();

        return view('admin.staff.index', compact('staff', 'totp', 'off'));
    }

    public function create(): View
    {
        return view('admin.staff.form', ['staff' => new AdminUser(['role' => 'viewer'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('admin_users', 'email')],
            'role' => ['required', Rule::in(array_keys(AdminUser::ROLES))],
        ], [], ['name' => '氏名', 'email' => 'メールアドレス', 'role' => '権限']);
        $data['email'] = mb_strtolower($data['email']);
        $staff = AdminUser::create($data + ['password' => Invitations::randomPassword()]);
        AuditLog::record('staff.created', $request->user('admin'), $staff, null, ['email' => $staff->email, 'role' => $staff->role]);
        $this->invitations->send($staff);

        return redirect()->route('admin.staff.index')->with('status', $staff->name.' さんを追加し、パスワード設定の案内メールを送りました。');
    }

    public function edit(AdminUser $staff): View
    {
        return view('admin.staff.form', ['staff' => $staff, 'usesTotp' => $staff->usesTotp()]);
    }

    public function update(Request $request, AdminUser $staff): RedirectResponse
    {
        $me = $request->user('admin');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'role' => ['required', Rule::in(array_keys(AdminUser::ROLES))],
            'status' => ['required', Rule::in(['active', 'suspended'])],
        ], [], ['name' => '氏名', 'role' => '権限', 'status' => '状態']);

        if ($staff->is($me) && ($data['role'] !== $staff->role || $data['status'] !== $staff->status)) {
            throw ValidationException::withMessages(['role' => '自分自身の権限・状態は変更できません。別のスーパー管理者に依頼してください。']);
        }
        $losesSuper = $staff->role === 'super' && $staff->status === 'active' && ($data['role'] !== 'super' || $data['status'] !== 'active');
        if ($losesSuper && AdminUser::where('role', 'super')->where('status', 'active')->count() <= 1) {
            throw ValidationException::withMessages(['role' => '有効なスーパー管理者が1人もいなくなるため、変更できません。']);
        }

        $before = $staff->only(['name', 'role', 'status']);
        $staff->update($data);
        if ($before !== $staff->only(['name', 'role', 'status'])) {
            AuditLog::record('staff.updated', $me, $staff, $before, $staff->only(['name', 'role', 'status']));
        }

        return redirect()->route('admin.staff.index')->with('status', $staff->name.' さんの情報を更新しました。');
    }

    /** Back to e-mail codes when the authenticator app is lost (identity checked off-line first). */
    public function resetTwoFactor(Request $request, AdminUser $staff): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        if ($staff->is($request->user('admin'))) {
            throw ValidationException::withMessages(['reason' => '自分自身の2段階認証はリセットできません。']);
        }
        if (! $staff->usesTotp()) {
            // Only an authenticator app can be lost; resetting e-mail or switched-off 2FA would turn it on or change nothing.
            throw ValidationException::withMessages(['reason' => 'この担当者は認証アプリを使っていないため、リセットする必要はありません。']);
        }
        TwoFactorSetting::where('user_type', 'admin')->where('user_id', $staff->id)
            ->update(['method' => 'email', 'totp_secret' => null, 'totp_confirmed_at' => null, 'totp_last_timestep' => null, 'backup_codes' => null]);
        $this->browsers->forgetAll($staff);
        AuditLog::record('staff.2fa_reset', $request->user('admin'), $staff, ['method' => 'totp'], ['method' => 'email'], $data['reason']);
        $this->twoFactor->notify($staff, '管理者による2段階認証のリセット（メール方式に戻しました）');

        return redirect()->route('admin.staff.edit', $staff)->with('status', '2段階認証をメール方式に戻しました。');
    }

    public function resendInvitation(Request $request, AdminUser $staff): RedirectResponse
    {
        $this->invitations->send($staff);
        AuditLog::record('staff.invitation_resent', $request->user('admin'), $staff);

        return redirect()->route('admin.staff.edit', $staff)->with('status', 'パスワード設定の案内メールを再送しました。');
    }
}
