<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks\Deliverer;
use App\Services\Webhooks\Events;
use App\Services\Webhooks\HostResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Webhook endpoints (API・開発者): add, edit, enable / disable, new signing secret (the old one
 * still signs for 24 hours), test send, delivery log and manual resend. Owners change; staff view.
 */
class WebhookEndpointController extends Controller
{
    public function store(Request $request, HostResolver $resolver): View|RedirectResponse
    {
        $user = $this->owner($request);
        $merchant = $user->merchant;
        if (! $merchant->usesOnline()) {
            return back()->with('error', 'オンライン決済のご利用がない契約です。ご利用をご希望の場合は、サポートまでお問い合わせください。');
        }
        $data = $this->validated($request, $resolver, true);
        $livemode = $data['mode'] === 'live';
        if (WebhookEndpoint::where('merchant_id', $merchant->id)->where('livemode', $livemode)->count() >= WebhookEndpoint::MAX_PER_MODE) {
            return back()->withInput()->with('error', '送信先は本番・テストそれぞれ'.WebhookEndpoint::MAX_PER_MODE.'件までです。');
        }
        $secret = WebhookEndpoint::newSecret();
        $endpoint = WebhookEndpoint::create(['public_id' => WebhookEndpoint::newPublicId(), 'merchant_id' => $merchant->id, 'livemode' => $livemode,
            'url' => $data['url'], 'description' => $data['description'] ?? null, 'enabled_events' => $data['events'],
            'secret' => $secret, 'created_by' => $user->id]);
        AuditLog::record('webhook_endpoint.created', $user, $endpoint, null, ['livemode' => $livemode]);

        return $this->show($request, $endpoint, ['secret' => $secret, 'url' => $endpoint->url, 'rotated' => false]);
    }

    public function show(Request $request, WebhookEndpoint $endpoint, ?array $secret = null): View
    {
        $this->own($request, $endpoint);

        return view('merchant.api.webhook', [
            'endpoint' => $endpoint, 'secret' => $secret, 'isOwner' => $request->user('merchant')->role === 'owner',
            'deliveries' => $endpoint->deliveries()->with('event')->latest('id')->limit(50)->get(),
        ]);
    }

    public function update(Request $request, WebhookEndpoint $endpoint, HostResolver $resolver): RedirectResponse
    {
        $user = $this->owner($request);
        $this->own($request, $endpoint);
        $data = $this->validated($request, $resolver, false);
        $endpoint->update(['url' => $data['url'], 'description' => $data['description'] ?? null, 'enabled_events' => $data['events']]);
        AuditLog::record('webhook_endpoint.updated', $user, $endpoint, null, ['fields' => array_keys($endpoint->getChanges())]);

        return redirect()->route('merchant.webhooks.show', $endpoint)->with('status', '送信先を更新しました。');
    }

    public function toggle(Request $request, WebhookEndpoint $endpoint): RedirectResponse
    {
        $user = $this->owner($request);
        $this->own($request, $endpoint);
        $enable = $endpoint->disabled_at !== null;
        $endpoint->update($enable ? ['disabled_at' => null, 'disabled_reason' => null, 'failing_since' => null]
            : ['disabled_at' => now(), 'disabled_reason' => 'manual']);
        AuditLog::record($enable ? 'webhook_endpoint.enabled' : 'webhook_endpoint.disabled', $user, $endpoint);

        return back()->with('status', $enable ? '送信先を有効にしました。これから起きるイベントを通知します（停止中の分は、送信ログから再送できます）。'
            : '送信先を無効にしました。再び有効にするまで通知しません。');
    }

    public function rotate(Request $request, WebhookEndpoint $endpoint): View
    {
        $user = $this->owner($request);
        $this->own($request, $endpoint);
        $secret = WebhookEndpoint::newSecret();
        $endpoint->update(['old_secret' => $endpoint->secret, 'old_secret_expires_at' => now()->addHours(WebhookEndpoint::ROTATION_HOURS), 'secret' => $secret]);
        AuditLog::record('webhook_endpoint.secret_rotated', $user, $endpoint);

        return $this->show($request, $endpoint, ['secret' => $secret, 'url' => $endpoint->url, 'rotated' => true]);
    }

    public function destroy(Request $request, WebhookEndpoint $endpoint): RedirectResponse
    {
        $user = $this->owner($request);
        $this->own($request, $endpoint);
        $endpoint->delete();
        AuditLog::record('webhook_endpoint.deleted', $user, $endpoint);

        return redirect()->route('merchant.api')->with('status', '送信先を削除しました。');
    }

    /** Sends a "ping" event to this endpoint now and shows what came back. */
    public function ping(Request $request, WebhookEndpoint $endpoint, Events $events, Deliverer $deliverer): RedirectResponse
    {
        $this->owner($request);
        $this->own($request, $endpoint);
        $event = $events->record($endpoint->merchant_id, $endpoint->livemode, 'ping',
            ['object' => 'ping', 'message' => 'みなペイ Crypto からのテスト送信です。'], null, $endpoint);

        return $this->result($deliverer->attempt($event->deliveries()->first(), true), 'テスト送信');
    }

    public function redeliver(Request $request, WebhookEndpoint $endpoint, WebhookDelivery $delivery, Deliverer $deliverer): RedirectResponse
    {
        $this->owner($request);
        $this->own($request, $endpoint);
        abort_unless($delivery->webhook_endpoint_id === $endpoint->id, 404);

        return $this->result($deliverer->attempt($delivery, true), '再送');
    }

    private function result(WebhookDelivery $d, string $what): RedirectResponse
    {
        $back = redirect()->route('merchant.webhooks.show', $d->endpoint);
        if ($d->status === 'succeeded') {
            return $back->with('status', "{$what}しました（応答 {$d->response_status}、{$d->duration_ms}ms）。");
        }
        $why = $d->error === 'http_status' ? '応答 '.$d->response_status : (WebhookDelivery::ERRORS[$d->error] ?? '失敗');

        return $back->with('error', "{$what}に失敗しました（{$why}）。");
    }

    /** @return array{url: string, description: ?string, events: ?array, mode?: string} */
    private function validated(Request $request, HostResolver $resolver, bool $creating): array
    {
        $data = Validator::make($request->all(), [
            'url' => ['required', 'string', 'max:2000', 'url:https'],
            'description' => ['nullable', 'string', 'max:100'],
            'mode' => [Rule::requiredIf($creating), Rule::in(['live', 'test'])],
            'scope' => ['required', Rule::in(['all', 'selected'])],
            'events' => ['nullable', 'array', 'required_if:scope,selected'],
            'events.*' => [Rule::in(array_keys(WebhookEndpoint::EVENTS))],
        ], [
            'url.url' => '送信先 URL は https:// で始まる URL にしてください。',
            'events.required_if' => '通知するイベントを1つ以上選んでください。',
        ], ['url' => '送信先 URL', 'description' => 'メモ', 'mode' => 'モード', 'events' => 'イベント'])->validate();
        $host = trim((string) parse_url($data['url'], PHP_URL_HOST), '[]');
        $ips = $host !== '' ? $resolver->resolve($host) : [];
        if (! $ips) {
            throw ValidationException::withMessages(['url' => 'この URL のホスト名を確認できませんでした（DNS に登録されているか確認してください）。']);
        }
        if (collect($ips)->contains(fn ($ip) => ! HostResolver::isPublic($ip))) {
            throw ValidationException::withMessages(['url' => '社内ネットワーク・ループバックなど、インターネット上にない宛先には送信できません。']);
        }
        $data['events'] = $data['scope'] === 'all' ? null : array_values(array_unique($data['events']));

        return $data;
    }

    private function owner(Request $request)
    {
        $user = $request->user('merchant');
        abort_unless($user->role === 'owner', 403, 'Webhook の設定は、オーナー権限のユーザーだけが行えます。');

        return $user;
    }

    private function own(Request $request, WebhookEndpoint $endpoint): void
    {
        abort_unless($endpoint->merchant_id === $request->user('merchant')->merchant_id, 404);
    }
}
