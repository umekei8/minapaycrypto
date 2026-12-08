<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\ApiRequest;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * API・開発者: secret keys (issued, rotated with 24 hours of overlap, revoked) and the call log.
 * Only owners manage keys. A new key is shown in the response itself, once, and never stored in plain text.
 */
class ApiKeyController extends Controller
{
    public function index(Request $request, ?string $plain = null): View
    {
        $user = $request->user('merchant');
        $merchant = $user->merchant;

        return view('merchant.api.index', [
            'merchant' => $merchant, 'isOwner' => $user->role === 'owner', 'plain' => $plain,
            'keys' => ApiKey::where('merchant_id', $merchant->id)->whereNull('revoked_at')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->latest('id')->get(),
            'requests' => ApiRequest::where('merchant_id', $merchant->id)->latest('id')->limit(50)->get(),
            'base' => rtrim(url('/'), '/'),
        ]);
    }

    /** First key, or a rotation: the current key keeps working for 24 hours. */
    public function store(Request $request): View|RedirectResponse
    {
        $user = $request->user('merchant');
        abort_unless($user->role === 'owner', 403, 'APIキーの発行は、オーナー権限のユーザーだけが行えます。');
        $merchant = $user->merchant;
        if (! $merchant->usesOnline()) {
            return back()->with('error', 'オンライン決済のご利用がない契約です。ご利用をご希望の場合は、サポートまでお問い合わせください。');
        }
        $current = ApiKey::where('merchant_id', $merchant->id)->whereNull('revoked_at')->whereNull('expires_at')->get();
        foreach ($current as $old) {
            $old->update(['expires_at' => now()->addHours(ApiKey::ROTATION_HOURS)]);
        }
        [$key, $plain] = ApiKey::issue($merchant, $user);
        AuditLog::record($current->isEmpty() ? 'api_key.issued' : 'api_key.rotated', $user, $key, null, ['last4' => $key->last4]);

        return $this->index($request, $plain);
    }

    public function revoke(Request $request, ApiKey $key): RedirectResponse
    {
        $user = $request->user('merchant');
        abort_unless($user->role === 'owner', 403, 'APIキーの失効は、オーナー権限のユーザーだけが行えます。');
        abort_unless($key->merchant_id === $user->merchant_id, 404);
        $key->update(['revoked_at' => now()]);
        AuditLog::record('api_key.revoked', $user, $key, null, ['last4' => $key->last4]);

        return redirect()->route('merchant.api')->with('status', 'APIキー（末尾 '.$key->last4.'）を失効させました。このキーでの呼び出しはすぐにエラーになります。');
    }
}
