<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\Merchant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** 設定: payment mode, who bears the platform fee, and the currencies offered. Applies to new payments. */
class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('merchant.settings', [
            'm' => $request->user('merchant')->merchant,
            'currencies' => Currency::where('enabled', true)->orderBy('sort')->get(),
            'isOwner' => $request->user('merchant')->role === 'owner',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user('merchant');
        abort_unless($user->role === 'owner', 403, '設定の変更は、オーナー権限のユーザーだけが行えます。');
        $codes = Currency::where('enabled', true)->orderBy('sort')->pluck('code')->all();
        $data = $request->validate([
            'payment_mode' => ['required', Rule::in(array_keys(Merchant::PAYMENT_MODES))],
            'fee_payer' => ['required', Rule::in(array_keys(Merchant::FEE_PAYERS))],
            'enabled_currencies' => ['required', 'array', 'min:1'],
            'enabled_currencies.*' => [Rule::in($codes)],
        ], ['enabled_currencies.required' => '使う通貨を1つ以上選んでください。'], ['payment_mode' => '決済モード', 'fee_payer' => '利用料の負担', 'enabled_currencies' => '使う通貨']);
        $data['enabled_currencies'] = array_values(array_intersect($codes, $data['enabled_currencies']));
        $merchant = $user->merchant;
        $before = $merchant->only(array_keys($data));
        $changed = array_keys(array_filter($data, fn ($v, $k) => $v != $before[$k], ARRAY_FILTER_USE_BOTH));
        if (! $changed) {
            // Saved as it is: the settings were looked at (はじめにやること on the dashboard counts this as done).
            AuditLog::record('merchant.settings_confirmed', $user, $merchant);

            return back()->with('status', '変更はありませんでした。');
        }
        $merchant->update($data);
        AuditLog::record('merchant.settings_updated', $user, $merchant, array_intersect_key($before, array_flip($changed)), array_intersect_key($data, array_flip($changed)));

        return back()->with('status', '設定を保存しました。これから作成する決済に適用されます。');
    }

    /** 通知: where payment and alert mails go, and which payment events are mailed (owner only). */
    public function updateNotifications(Request $request): RedirectResponse
    {
        $user = $request->user('merchant');
        abort_unless($user->role === 'owner', 403, '設定の変更は、オーナー権限のユーザーだけが行えます。');
        $data = $request->validate([
            'notify_email' => ['nullable', 'email:rfc', 'max:191'],
            'notify_level' => ['required', Rule::in(array_keys(Merchant::NOTIFY_LEVELS))],
        ], [], ['notify_email' => '通知メールの送信先', 'notify_level' => '通知するイベント']);
        $data['notify_email'] = ($data['notify_email'] ?? null) ?: null;
        $merchant = $user->merchant;
        $before = $merchant->only(array_keys($data));
        $changed = array_keys(array_filter($data, fn ($v, $k) => $v !== $before[$k], ARRAY_FILTER_USE_BOTH));
        if (! $changed) {
            // Saved as it is: the settings were looked at (はじめにやること on the dashboard counts this as done).
            AuditLog::record('merchant.settings_confirmed', $user, $merchant);

            return back()->with('status', '変更はありませんでした。');
        }
        $merchant->update($data);
        // Field names only: the audit trail does not need the address itself.
        AuditLog::record('merchant.notifications_updated', $user, $merchant, null, ['changed' => $changed, 'notify_level' => $data['notify_level']]);

        return back()->with('status', '通知の設定を保存しました。');
    }

    /** 店印: an image printed on the merchant's invoices (owner only). */
    public function updateSeal(Request $request): RedirectResponse
    {
        $user = $request->user('merchant');
        abort_unless($user->role === 'owner', 403, '設定の変更は、オーナー権限のユーザーだけが行えます。');
        $request->validate(['seal' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:512', 'dimensions:min_width=60,min_height=60,max_width=2000,max_height=2000']],
            ['seal.dimensions' => '店印の画像は、縦横とも60〜2000ピクセルにしてください。'], ['seal' => '店印の画像']);
        $merchant = $user->merchant;
        $file = $request->file('seal');
        $ext = $file->extension() === 'png' ? 'png' : 'jpg';
        $old = $merchant->seal_path;
        $merchant->update(['seal_path' => $file->storeAs('seals', $merchant->id.'-'.Str::random(12).'.'.$ext, 'local')]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }
        AuditLog::record('merchant.seal_updated', $user, $merchant);

        return back()->with('status', '店印を登録しました。これから表示する請求書に印字されます。');
    }

    public function destroySeal(Request $request): RedirectResponse
    {
        $user = $request->user('merchant');
        abort_unless($user->role === 'owner', 403, '設定の変更は、オーナー権限のユーザーだけが行えます。');
        $merchant = $user->merchant;
        if ($merchant->seal_path) {
            Storage::disk('local')->delete($merchant->seal_path);
            $merchant->update(['seal_path' => null]);
            AuditLog::record('merchant.seal_deleted', $user, $merchant);
        }

        return back()->with('status', '店印を削除しました。');
    }
}
