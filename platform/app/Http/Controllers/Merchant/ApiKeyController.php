<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\ApiRequest;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * API・開発者: secret keys per mode (live / test; issued, rotated with 24 hours of overlap, revoked),
 * webhook endpoints, recent test payments and the call log.
 * Only owners manage keys. A new key is shown in the response itself, once, and never stored in plain text.
 */
class ApiKeyController extends Controller
{
    public function index(Request $request, ?string $plain = null): View
    {
        $user = $request->user('merchant');
        $merchant = $user->merchant;
        $endpoints = WebhookEndpoint::where('merchant_id', $merchant->id)->orderByDesc('livemode')->orderBy('id')->get();
        $last = WebhookDelivery::whereIn('webhook_endpoint_id', $endpoints->pluck('id'))->whereNotNull('last_attempt_at')
            ->orderByDesc('last_attempt_at')->get()->unique('webhook_endpoint_id')->keyBy('webhook_endpoint_id');

        return view('merchant.api.index', [
            'merchant' => $merchant, 'isOwner' => $user->role === 'owner', 'plain' => $plain,
            'keys' => ApiKey::where('merchant_id', $merchant->id)->whereNull('revoked_at')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->latest('id')->get(),
            'endpoints' => $endpoints, 'lastDelivery' => $last,
            'testPayments' => Payment::anyMode()->where('merchant_id', $merchant->id)->where('livemode', false)->latest('id')->limit(10)->get(),
            'requests' => ApiRequest::where('merchant_id', $merchant->id)->latest('id')->limit(50)->get(),
            'base' => rtrim(url('/'), '/'),
        ]);
    }

    /** First key, or a rotation (per mode): the current key keeps working for 24 hours. */
    public function store(Request $request): View|RedirectResponse
    {
        $livemode = $request->input('mode') !== 'test';
        $user = $request->user('merchant');
        abort_unless($user->role === 'owner', 403, 'APIキーの発行は、オーナー権限のユーザーだけが行えます。');
        $merchant = $user->merchant;
        if (! $merchant->usesOnline()) {
            return back()->with('error', 'オンライン決済のご利用がない契約です。ご利用をご希望の場合は、サポートまでお問い合わせください。');
        }
        $current = ApiKey::where('merchant_id', $merchant->id)->where('livemode', $livemode)->whereNull('revoked_at')->whereNull('expires_at')->get();
        foreach ($current as $old) {
            $old->update(['expires_at' => now()->addHours(ApiKey::ROTATION_HOURS)]);
        }
        [$key, $plain] = ApiKey::issue($merchant, $user, $livemode);
        // A rotated key keeps the IP allowlist of the key it replaces.
        if ($ips = $current->sortByDesc('id')->first()?->allowed_ips) {
            $key->update(['allowed_ips' => $ips]);
        }
        AuditLog::record($current->isEmpty() ? 'api_key.issued' : 'api_key.rotated', $user, $key, null, ['last4' => $key->last4, 'livemode' => $livemode]);

        return $this->index($request, $plain);
    }

    /** IP allowlist of one key: empty = any address. */
    public function ips(Request $request, ApiKey $key): RedirectResponse
    {
        $user = $request->user('merchant');
        abort_unless($user->role === 'owner', 403, 'IPアドレス制限の変更は、オーナー権限のユーザーだけが行えます。');
        abort_unless($key->merchant_id === $user->merchant_id && $key->isUsable(), 404);
        $request->validate(['ips' => ['nullable', 'string', 'max:2000']], [], ['ips' => '許可するIPアドレス']);
        [$ips, $bad] = ApiKey::parseIps($request->input('ips'));
        if ($bad !== []) {
            return back()->withErrors(['ips' => 'IPアドレスの形式が正しくありません：'.implode('、', array_slice($bad, 0, 5))])->withInput();
        }
        if (count($ips) > ApiKey::MAX_IPS) {
            return back()->withErrors(['ips' => '許可するIPアドレスは'.ApiKey::MAX_IPS.'件までです。'])->withInput();
        }
        $before = $key->allowed_ips ?: [];
        $key->update(['allowed_ips' => $ips ?: null]);
        AuditLog::record('api_key.ips_changed', $user, $key, ['allowed_ips' => $before], ['allowed_ips' => $ips]);

        return redirect()->route('merchant.api')->with('status', $ips === []
            ? 'APIキー（末尾 '.$key->last4.'）のIPアドレス制限を解除しました。'
            : 'APIキー（末尾 '.$key->last4.'）は、登録した '.count($ips).' 件のIPアドレスからだけ使えるようになりました。');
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
