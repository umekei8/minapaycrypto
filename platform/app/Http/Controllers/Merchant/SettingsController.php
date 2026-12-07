<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\Merchant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            return back()->with('status', '変更はありませんでした。');
        }
        $merchant->update($data);
        AuditLog::record('merchant.settings_updated', $user, $merchant, array_intersect_key($before, array_flip($changed)), array_intersect_key($data, array_flip($changed)));

        return back()->with('status', '設定を保存しました。これから作成する決済に適用されます。');
    }
}
