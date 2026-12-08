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
        AuditLog::record($current->isEmpty() ? 'api_key.issued' : 'api_key.rotated', $user, $key, null, ['last4' => $key->last4, 'livemode' => $livemode]);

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
