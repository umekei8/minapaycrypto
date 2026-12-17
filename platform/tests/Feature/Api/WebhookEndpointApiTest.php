<?php

namespace Tests\Feature\Api;

use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class WebhookEndpointApiTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private string $test;

    private string $live;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->test = ApiKey::issue($this->merchant, null, false)[1];
        $this->live = ApiKey::issue($this->merchant, null)[1];
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            public function resolve(string $host): array
            {
                return match ($host) {
                    'internal.example.com' => ['10.0.0.5'],
                    'nowhere.example.com' => [],
                    default => ['93.184.216.34'],
                };
            }
        });
    }

    private function api(string $key): static
    {
        return $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json']);
    }

    public function test_terminal_only_contract_cannot_add_a_live_endpoint(): void
    {
        $this->merchant->update(['usage' => 'terminal']);
        $body = ['url' => 'https://shop.example.com/h', 'enabled_events' => ['*']];
        $this->api($this->live)->postJson('/api/v1/webhook_endpoints', $body)->assertStatus(403)->assertJsonPath('error.code', 'online_not_enabled');
        $this->api($this->test)->postJson('/api/v1/webhook_endpoints', $body)->assertCreated();
    }

    public function test_create_list_update_rotate_and_delete(): void
    {
        $url = '/api/v1/webhook_endpoints';
        $this->api($this->test)->postJson($url, ['url' => 'http://shop.example.com/h', 'enabled_events' => ['*']])->assertStatus(400)->assertJsonPath('error.param', 'url');
        $this->api($this->test)->postJson($url, ['url' => 'https://internal.example.com/h', 'enabled_events' => ['*']])->assertStatus(400)->assertJsonPath('error.param', 'url');
        $this->api($this->test)->postJson($url, ['url' => 'https://nowhere.example.com/h', 'enabled_events' => ['*']])->assertStatus(400);
        $this->api($this->test)->postJson($url, ['url' => 'https://shop.example.com/h'])->assertStatus(400)->assertJsonPath('error.param', 'enabled_events');
        $this->api($this->test)->postJson($url, ['url' => 'https://shop.example.com/h', 'enabled_events' => ['payment.nope']])->assertStatus(400);
        $this->api($this->test)->postJson($url, ['url' => 'https://shop.example.com/h', 'enabled_events' => ['*', 'payment.confirmed']])->assertStatus(400);

        $res = $this->api($this->test)->withHeaders(['Idempotency-Key' => 'we-1'])->postJson($url, ['url' => 'https://shop.example.com/h',
            'description' => 'テスト環境', 'enabled_events' => ['payment.confirmed', 'refund.verified']])
            ->assertCreated()->assertJson(['object' => 'webhook_endpoint', 'url' => 'https://shop.example.com/h', 'description' => 'テスト環境',
                'enabled_events' => ['payment.confirmed', 'refund.verified'], 'status' => 'enabled', 'livemode' => false, 'created' => '2026-12-10T12:00:00+09:00']);
        $id = $res->json('id');
        $secret = $res->json('secret');
        $this->assertStringStartsWith('whsec_', $secret);
        $this->assertSame($secret, WebhookEndpoint::where('public_id', $id)->first()->secret);
        $this->api($this->test)->withHeaders(['Idempotency-Key' => 'we-1'])->postJson($url, ['url' => 'https://shop.example.com/h',
            'description' => 'テスト環境', 'enabled_events' => ['payment.confirmed', 'refund.verified']])->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, WebhookEndpoint::count());

        // The secret is shown only on create / rotate; other keys' mode is separate.
        $this->api($this->test)->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.secret');
        $this->api($this->test)->getJson("{$url}/{$id}")->assertOk()->assertJsonMissingPath('secret');
        $this->api($this->live)->getJson($url)->assertJsonCount(0, 'data');
        $this->api($this->live)->getJson("{$url}/{$id}")->assertNotFound()->assertJsonPath('error.code', 'resource_missing');

        // Update: all events, then disable / enable.
        $this->api($this->test)->postJson("{$url}/{$id}", ['enabled_events' => ['*']])->assertOk()->assertJson(['enabled_events' => ['*'], 'description' => 'テスト環境']);
        $this->assertNull(WebhookEndpoint::first()->enabled_events);
        $this->api($this->test)->postJson("{$url}/{$id}", ['url' => 'https://internal.example.com/x'])->assertStatus(400);
        $this->api($this->test)->postJson("{$url}/{$id}", ['disabled' => true])->assertOk()->assertJson(['status' => 'disabled', 'disabled_reason' => 'manual']);
        WebhookEndpoint::first()->update(['failing_since' => now()->subDay()]);
        $this->api($this->test)->postJson("{$url}/{$id}", ['disabled' => false, 'description' => null])->assertOk()
            ->assertJson(['status' => 'enabled', 'disabled_reason' => null, 'failing_since' => null, 'description' => null]);

        // Rotate: a new secret, the old one signs for 24 hours.
        $rot = $this->api($this->test)->postJson("{$url}/{$id}/rotate_secret")->assertOk()->assertJsonPath('previous_secret_expires_at', '2026-12-11T12:00:00+09:00');
        $this->assertNotSame($secret, $rot->json('secret'));
        $this->assertSame([$rot->json('secret'), $secret], WebhookEndpoint::first()->signingSecrets());

        $this->assertSame(['webhook_endpoint.created', 'webhook_endpoint.updated', 'webhook_endpoint.disabled', 'webhook_endpoint.enabled', 'webhook_endpoint.updated', 'webhook_endpoint.secret_rotated'],
            AuditLog::where('action', 'like', 'webhook_endpoint.%')->orderBy('id')->pluck('action')->all());
        $this->assertSame('api', AuditLog::where('action', 'webhook_endpoint.created')->value('actor_type'));

        $this->api($this->live)->deleteJson("{$url}/{$id}")->assertNotFound();
        $this->api($this->test)->deleteJson("{$url}/{$id}")->assertOk()->assertJson(['id' => $id, 'deleted' => true]);
        $this->assertSame(0, WebhookEndpoint::count());
    }

    public function test_five_per_mode(): void
    {
        for ($i = 0; $i < WebhookEndpoint::MAX_PER_MODE; $i++) {
            $this->api($this->live)->postJson('/api/v1/webhook_endpoints', ['url' => "https://shop.example.com/{$i}", 'enabled_events' => ['*']])->assertCreated();
        }
        $this->api($this->live)->postJson('/api/v1/webhook_endpoints', ['url' => 'https://shop.example.com/x', 'enabled_events' => ['*']])
            ->assertStatus(400)->assertJsonPath('error.code', 'webhook_endpoint_limit');
        $this->api($this->test)->postJson('/api/v1/webhook_endpoints', ['url' => 'https://shop.example.com/x', 'enabled_events' => ['*']])->assertCreated();
    }

    public function test_the_signing_secret_is_not_kept_in_plain_text_for_idempotent_replays(): void
    {
        $res = $this->api($this->test)->withHeaders(['Idempotency-Key' => 'we-secret'])->postJson('/api/v1/webhook_endpoints',
            ['url' => 'https://shop.example.com/h', 'enabled_events' => ['*']])->assertCreated();
        $secret = $res->json('secret');
        $this->assertStringStartsWith('whsec_', $secret);
        $this->assertStringNotContainsString($secret, (string) DB::table('api_idempotency_keys')->value('response'));
        $this->api($this->test)->withHeaders(['Idempotency-Key' => 'we-secret'])->postJson('/api/v1/webhook_endpoints',
            ['url' => 'https://shop.example.com/h', 'enabled_events' => ['*']])->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('secret', $secret);
        $this->assertSame(1, WebhookEndpoint::count());
    }
}
