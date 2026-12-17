<?php

namespace Tests\Feature\Api;

use App\Models\ApiKey;
use App\Services\Webhooks\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/**
 * Adversarial input against every /v1 route: wrong types, oversized and odd strings, bad JSON, path
 * tricks, foreign IDs. Whatever comes in, the API answers in its JSON error shape and never with a 5xx.
 */
class HostileInputTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private const PARAMS = ['amount_jpy', 'amount', 'cancel_url', 'cancellation_reason', 'created', 'crypto', 'currency', 'customer',
        'customer_email', 'customer_name', 'description', 'disabled', 'due_date', 'enabled_events', 'ending_before', 'expires_at',
        'expires_in', 'from', 'group_by', 'honorific', 'issued_on', 'limit', 'lines', 'margin', 'memo', 'message', 'metadata', 'method',
        'mode', 'notes', 'notify_customer', 'order_id', 'payment', 'platform_fee', 'platform_fee_payer', 'prices_include_tax', 'reason',
        'refunded_at', 'refunds', 'registration_number', 'reusable', 'send', 'size', 'starting_after', 'status', 'success_url', 'title',
        'to', 'type', 'url'];

    protected string $test;

    protected string $live;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->test = ApiKey::issue($this->merchant, null, false)[1];
        $this->live = ApiKey::issue($this->merchant, null)[1];
        Http::fake(['*' => Http::response([], 200)]);
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            public function resolve(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
    }

    protected function api(string $key): static
    {
        // Thousands of requests in one test: keep the per-second limit out of the way.
        Cache::flush();

        return $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json']);
    }

    private function assertJsonError(TestResponse $r, string $what, ?int $status = null): void
    {
        $code = $r->getStatusCode();
        $this->assertLessThan(500, $code, "$what → $code ".mb_substr((string) $r->getContent(), 0, 400));
        $this->assertStringContainsString('application/json', (string) $r->headers->get('Content-Type'), $what);
        $this->assertIsArray(json_decode((string) $r->getContent(), true), "$what: body is not JSON");
        if ($code >= 400) {
            $this->assertIsString($r->json('error.code'), "$what: no error.code");
            $this->assertIsString($r->json('error.message'), "$what: no error.message");
        }
        if ($status !== null) {
            $this->assertSame($status, $code, "$what ".mb_substr((string) $r->getContent(), 0, 400));
        }
    }

    /** Real IDs of every resource, so hostile bodies reach the validators behind the lookups. */
    private function fixtures(): array
    {
        $api = fn () => $this->api($this->test);
        $pay = $api()->postJson('/api/v1/payments', ['amount_jpy' => 5000, 'currency' => 'ETH'])->assertCreated()->json('id');
        $api()->postJson("/api/v1/test/payments/{$pay}/confirm")->assertOk();
        $refund = $api()->postJson("/api/v1/payments/{$pay}/refunds", ['amount_jpy' => 1000, 'method' => 'bank_transfer'])->json('id');
        $link = $api()->postJson('/api/v1/payment_links', ['amount_jpy' => 1200, 'description' => 'x'])->json('id');
        $inv = $api()->postJson('/api/v1/invoices', ['customer' => ['name' => '山田'], 'lines' => [['description' => 'a', 'quantity' => 1, 'unit_amount_jpy' => 1000]]])->json('id');
        $we = $api()->postJson('/api/v1/webhook_endpoints', ['url' => 'https://example.com/hook', 'enabled_events' => ['*']])->json('id');
        $evt = $api()->getJson('/api/v1/events')->json('data.0.id');

        return ['payments' => $pay, 'refunds' => $refund ?? 'RF-0001', 'payment_links' => $link ?? 'plink_x', 'invoices' => $inv ?? 'inv_x',
            'webhook_endpoints' => $we ?? 'we_x', 'events' => $evt ?? 'evt_x'];
    }

    private function routes(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with((string) $route->getName(), 'api.v1.')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $out[] = [$method, '/'.$route->uri()];
            }
        }
        $this->assertGreaterThan(35, count($out));

        return $out;
    }

    private function fill(string $uri, string $id, array $ids): string
    {
        $resource = explode('/', trim(substr($uri, strlen('/api/v1/')), '/'))[0];
        $resource = $resource === 'test' ? 'payments' : $resource;

        return str_replace(['{id}', '{action}'], [$id === '@' ? ($ids[$resource] ?? 'x') : rawurlencode($id), 'confirm'], $uri);
    }

    private static function garbage(): array
    {
        $odd = "\0\u{202E}😀<script>alert(1)</script>'\"; DROP TABLE payments;--".str_repeat('長', 3000);

        return [
            'nested arrays' => array_fill_keys(self::PARAMS, ['a' => ['b' => ['c']]]),
            'odd strings' => array_fill_keys(self::PARAMS, $odd),
            'huge ints' => array_fill_keys(self::PARAMS, PHP_INT_MAX),
            'negative' => array_fill_keys(self::PARAMS, -1),
            'floats' => array_fill_keys(self::PARAMS, 1.0E308),
            'bools' => array_fill_keys(self::PARAMS, true),
            'nulls' => array_fill_keys(self::PARAMS, null),
            'numeric strings' => array_fill_keys(self::PARAMS, '1e3'),
            'list of objects' => array_fill_keys(self::PARAMS, [['x' => 1], ['y' => [2]]]),
        ];
    }

    public function test_hostile_bodies_and_queries_never_cause_a_server_error(): void
    {
        $ids = $this->fixtures();
        foreach ($this->routes() as [$method, $uri]) {
            $url = $this->fill($uri, '@', $ids);
            foreach (self::garbage() as $name => $data) {
                foreach ([$this->test, $this->live] as $key) {
                    $r = $method === 'GET'
                        ? $this->api($key)->getJson($url.'?'.http_build_query($data))
                        : $this->api($key)->json($method, $url, $data, ['Idempotency-Key' => 'k-'.md5($method.$url.$name.$key)]);
                    $this->assertJsonError($r, "$method $url [$name]");
                }
            }
            $ids = $this->fixtures() + $ids;
        }
    }

    public function test_hostile_ids_in_the_path(): void
    {
        $ids = ['x', '0', '-1', '99999999999999999999999999', '../../../etc/passwd', '..', '%00', "pay_\0", ' ', '😀',
            str_repeat('a', 3000), "'; DROP TABLE payments;--", 'pay_'.str_repeat('Z', 20), 'RF-0001', 'MP-INV-0001', 'L-0001',
            'whd_1', 'evt_'.str_repeat('a', 24), 'we_'.str_repeat('a', 20), '1 OR 1=1', '%', '_', '*'];
        foreach ($this->routes() as [$method, $uri]) {
            if (! str_contains($uri, '{')) {
                continue;
            }
            foreach ($ids as $id) {
                $url = $this->fill($uri, $id, []);
                $this->assertJsonError($this->api($this->test)->json($method, $url, []), "$method $url");
            }
        }
    }

    public function test_bad_json_and_content_types(): void
    {
        $ids = $this->fixtures();
        $bodies = ['{bad json', '[1,2,3]', '"just a string"', 'null', '12', str_repeat('[', 5000).str_repeat(']', 5000), "\xff\xfe\xfd",
            '{"amount_jpy":1e999}', '{"amount_jpy":-0}', '{"amount_jpy":"１０００"}', '{"metadata":{"":"x"}}', '{"__proto__":{"x":1}}'];
        foreach ($this->routes() as [$method, $uri]) {
            if ($method === 'GET') {
                continue;
            }
            $url = $this->fill($uri, '@', $ids);
            foreach ($bodies as $i => $body) {
                foreach (['application/json', 'text/plain', 'application/x-www-form-urlencoded', 'multipart/form-data'] as $type) {
                    $this->api($this->test);
                    $r = $this->call($method, $url, [], [], [], $this->transformHeadersToServerVars([
                        'Authorization' => 'Bearer '.$this->test, 'Accept' => 'application/json', 'Content-Type' => $type,
                        'Idempotency-Key' => "raw-$i-".md5($type.$url),
                    ]), $body);
                    $this->assertJsonError(TestResponse::fromBaseResponse($r), "$method $url [$type #$i]");
                }
            }
            $ids = $this->fixtures() + $ids;
        }
    }

    public function test_authentication_cannot_be_tricked(): void
    {
        $revoked = ApiKey::issue($this->merchant, null);
        $revoked[0]->update(['revoked_at' => now()]);
        $headers = [
            'none' => [], 'empty bearer' => ['Authorization' => 'Bearer '], 'basic' => ['Authorization' => 'Basic '.base64_encode($this->live.':')],
            'lowercase scheme' => ['Authorization' => 'bearer x'], 'revoked' => ['Authorization' => 'Bearer '.$revoked[1]],
            'prefix only' => ['Authorization' => 'Bearer sk_live_'], 'truncated' => ['Authorization' => 'Bearer '.substr($this->live, 0, -1)],
            'extended' => ['Authorization' => 'Bearer '.$this->live.'x'], 'uppercased' => ['Authorization' => 'Bearer '.strtoupper($this->live)],
            'two keys' => ['Authorization' => 'Bearer '.$this->live.' '.$this->test], 'sql' => ['Authorization' => "Bearer ' OR '1'='1"],
            'huge' => ['Authorization' => 'Bearer '.str_repeat('a', 20000)], 'null byte' => ['Authorization' => "Bearer {$this->live}\0"],
            'publishable-like' => ['Authorization' => 'Bearer pk_live_'.substr($this->live, 8)],
        ];
        foreach ($headers as $name => $h) {
            $r = $this->flushHeaders()->withHeaders($h + ['Accept' => 'application/json'])->getJson('/api/v1/account');
            $this->assertJsonError($r, "auth [$name]", 401);
            $this->assertSame('invalid_api_key', $r->json('error.code'), $name);
        }
        // A key in the query string or body is not accepted either.
        $this->flushHeaders()->getJson('/api/v1/account?api_key='.$this->live)->assertStatus(401);
        $this->flushHeaders()->postJson('/api/v1/payments', ['amount_jpy' => 100, 'api_key' => $this->live])->assertStatus(401);
    }

    public function test_other_merchants_and_other_modes_cannot_be_reached(): void
    {
        $mine = $this->fixtures();
        $liveIds = [
            'payments' => $this->api($this->live)->postJson('/api/v1/payments', ['amount_jpy' => 3000, 'currency' => 'ETH'])->assertCreated()->json('id'),
            'payment_links' => $this->api($this->live)->postJson('/api/v1/payment_links', ['amount_jpy' => 1200, 'description' => 'x'])->json('id'),
        ];
        $other = $this->merchant->replicate(['code'])->fill(['code' => 'M-0002', 'email' => 'other@example.com']);
        $other->save();
        $otherKey = ApiKey::issue($other, null, false)[1];
        $otherLive = ApiKey::issue($other, null)[1];
        foreach ($this->routes() as [$method, $uri]) {
            if (! str_contains($uri, '{id}') || str_starts_with($uri, '/api/v1/test/') || $method === 'POST' && str_ends_with($uri, '/refunds')) {
                continue;
            }
            $url = $this->fill($uri, '@', $mine);
            $this->assertJsonError($this->api($otherKey)->json($method, $url, ['amount_jpy' => 1]), "other merchant $method $url", 404);
            $this->assertJsonError($this->api($otherLive)->json($method, $url, ['amount_jpy' => 1]), "other merchant live $method $url", 404);
        }
        // Test IDs are invisible to the live key and the other way round.
        $this->api($this->live)->getJson("/api/v1/payments/{$mine['payments']}")->assertNotFound();
        $this->api($this->test)->getJson("/api/v1/payments/{$liveIds['payments']}")->assertNotFound();
        $this->api($this->test)->getJson("/api/v1/payment_links/{$liveIds['payment_links']}")->assertNotFound();
        $this->api($this->live)->postJson("/api/v1/test/payments/{$liveIds['payments']}/confirm")->assertStatus(400);
        $this->api($otherKey)->postJson("/api/v1/test/payments/{$mine['payments']}/confirm")->assertNotFound();
        // Refunding someone else's payment creates nothing.
        $this->api($otherKey)->postJson("/api/v1/payments/{$mine['payments']}/refunds", ['amount_jpy' => 100, 'method' => 'bank_transfer'])->assertNotFound();
        // Lists never leak the other merchant's objects.
        foreach (['payments', 'refunds', 'payment_links', 'invoices', 'webhook_endpoints', 'events'] as $list) {
            $this->assertSame([], $this->api($otherKey)->getJson("/api/v1/$list")->assertOk()->json('data'), $list);
        }
    }

    public function test_pagination_and_filters_reject_nonsense(): void
    {
        $this->fixtures();
        // webhook_endpoints is a short unpaged list (a few per mode) and ignores limit.
        foreach (['payments', 'refunds', 'payment_links', 'invoices', 'events'] as $list) {
            foreach (['limit=0', 'limit=101', 'limit=-1', 'limit=abc', 'limit=1.5', 'limit[]=1'] as $q) {
                $this->assertJsonError($this->api($this->test)->getJson("/api/v1/$list?$q"), "$list?$q", 400);
            }
            // A filter the list supports is validated (bad value 400, unknown cursor 404);
            // a parameter the list does not support is ignored (200), as documented.
            $supported = [
                'payments' => ['ending_before', 'status', 'currency', 'created', 'order_id'],
                'refunds' => ['status'], 'invoices' => ['status'], 'payment_links' => [], 'events' => ['type'],
            ][$list];
            foreach (['starting_after=nope' => 404, 'starting_after[]=x' => 400, 'ending_before=nope' => 404, 'status[]=x' => 400,
                'type[]=x' => 400, 'currency[]=x' => 400, 'created=x' => 400, 'created[gte]=garbage' => 400, 'created[gte][]=1' => 400,
                'created[lt]=99999999999999999999' => 400, 'order_id[]=1' => 400] as $q => $code) {
                $param = strtok($q, '[=');
                $expected = $param === 'starting_after' || in_array($param, $supported, true) ? $code : 200;
                $r = $this->api($this->test)->getJson("/api/v1/$list?$q");
                $this->assertJsonError($r, "$list?$q", $expected === 200 ? null : $expected);
                $this->assertSame($expected, $r->getStatusCode(), "$list?$q");
            }
        }
        foreach (['amount_jpy=-1', 'amount_jpy=0', 'amount_jpy=1e9', 'amount_jpy[]=1', 'amount_jpy=100&platform_fee_payer=nobody', 'amount_jpy=100&platform_fee_payer[]=customer', 'amount_jpy=99999999999999999999'] as $q) {
            $r = $this->api($this->test)->getJson("/api/v1/quote?$q");
            $this->assertJsonError($r, "quote?$q", 400);
        }
        foreach (['from=x', 'from=2026-13-40', 'from[]=1', 'from=2026-12-01&to=2026-11-01', 'group_by=year', 'group_by[]=day',
            'from=0001-01-01&to=9999-12-31'] as $q) {
            $this->assertJsonError($this->api($this->test)->getJson("/api/v1/reports/summary?$q"), "summary?$q", 400);
        }
        foreach (['size=0', 'size=99999', 'size=abc', 'margin=-1', 'margin=999', 'size[]=1'] as $q) {
            $this->assertJsonError($this->api($this->test)->getJson('/api/v1/payments/pay_nope/qr?'.$q), "qr?$q");
        }
    }

    public function test_payment_amounts_and_strings_at_the_edges(): void
    {
        $cases = [
            [['amount_jpy' => 1000.5], 'fraction'], [['amount_jpy' => 1.0E20], 'float huge'],
            [['amount_jpy' => -100], 'negative'], [['amount_jpy' => PHP_INT_MAX], 'int max'], [['amount_jpy' => [1000]], 'array'],
            [['amount_jpy' => true], 'bool'], [['amount_jpy' => 1000, 'currency' => ['ETH']], 'currency array'], [['amount_jpy' => 1000, 'expires_in' => -5], 'negative expiry'],
            [['amount_jpy' => 1000, 'expires_in' => PHP_INT_MAX], 'huge expiry'], [['amount_jpy' => 1000, 'success_url' => 'javascript:alert(1)'], 'js url'],
            [['amount_jpy' => 1000, 'success_url' => 'file:///etc/passwd'], 'file url'], [['amount_jpy' => 1000, 'customer_email' => "a@b.c\r\nBcc: x@y.z"], 'header injection'],
            [['amount_jpy' => 1000, 'order_id' => str_repeat('x', 65)], 'long order id'], [['amount_jpy' => 1000, 'description' => str_repeat('長', 256)], 'long description'],
            [['amount_jpy' => 1000, 'metadata' => array_fill_keys(range(1, 51), 'v')], 'too many metadata'],
            [['amount_jpy' => 1000, 'metadata' => ['k' => ['nested' => 1]]], 'nested metadata'], [['amount_jpy' => 1000, 'metadata' => 'str'], 'metadata string'],
            [['amount_jpy' => 1000, 'metadata' => ['k' => str_repeat('v', 501)]], 'long metadata value'],
        ];
        foreach ($cases as [$body, $name]) {
            $r = $this->api($this->live)->postJson('/api/v1/payments', $body);
            $this->assertJsonError($r, "payment [$name]", 400);
        }
        // Odd but valid text is stored as sent, not mangled or executed.
        $odd = "<b>😀</b> \u{202E}'\"; DROP TABLE payments;--";
        $r = $this->api($this->test)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH', 'description' => $odd, 'metadata' => ['k' => $odd]]);
        $r->assertCreated()->assertJsonPath('description', $odd)->assertJsonPath('metadata.k', $odd);
        $this->api($this->test)->getJson('/api/v1/payments/'.$r->json('id'))->assertOk()->assertJsonPath('description', $odd);
    }

    public function test_idempotency_keys_under_abuse(): void
    {
        $body = ['amount_jpy' => 1000, 'currency' => 'ETH'];
        $first = $this->api($this->test)->postJson('/api/v1/payments', $body, ['Idempotency-Key' => 'same'])->assertCreated();
        $again = $this->api($this->test)->postJson('/api/v1/payments', $body, ['Idempotency-Key' => 'same'])->assertCreated();
        $this->assertSame($first->json('id'), $again->json('id'));
        $this->assertJsonError($this->api($this->test)->postJson('/api/v1/payments', ['amount_jpy' => 2000] + $body, ['Idempotency-Key' => 'same']), 'reuse with other body', 409);
        // Same key on another endpoint, or on the live key, is a separate request.
        $this->assertJsonError($this->api($this->test)->postJson('/api/v1/payment_links', ['amount_jpy' => 1000, 'description' => 'x'], ['Idempotency-Key' => 'same']), 'other endpoint');
        $live = $this->api($this->live)->postJson('/api/v1/payments', $body, ['Idempotency-Key' => 'same'])->assertCreated();
        $this->assertNotSame($first->json('id'), $live->json('id'));
        foreach ([str_repeat('k', 256), str_repeat('😀', 200), "a\0b", ' '] as $key) {
            $this->assertJsonError($this->api($this->test)->postJson('/api/v1/payments', $body, ['Idempotency-Key' => $key]), 'odd idempotency key');
        }
        $this->assertJsonError($this->api($this->test)->postJson('/api/v1/payments', $body, ['Idempotency-Key' => str_repeat('k', 256)]), 'long key', 400);
    }

    public function test_webhook_urls_cannot_point_inside(): void
    {
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            public function resolve(string $host): array
            {
                if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
                    return parent::resolve($host);
                }

                // What the system resolver answers for these names.
                return match ($host) {
                    'localhost', '0x7f000001', '2130706433' => ['127.0.0.1'],
                    'internal.example.com' => ['10.0.0.5'], 'v6.example.com' => ['::1'], 'meta.example.com' => ['169.254.169.254'],
                    default => ['93.184.216.34'],
                };
            }
        });
        foreach (['http://example.com/hook', 'https://127.0.0.1/hook', 'https://localhost/hook', 'https://[::1]/hook', 'https://10.0.0.1/',
            'https://169.254.169.254/latest/meta-data', 'https://internal.example.com/', 'https://v6.example.com/', 'https://meta.example.com/',
            'https://0x7f000001/', 'https://2130706433/', 'ftp://example.com/', 'javascript:alert(1)',
            'https://'.str_repeat('a', 2100).'.com/', 'https://exa mple.com/', ''] as $url) {
            $r = $this->api($this->test)->postJson('/api/v1/webhook_endpoints', ['url' => $url, 'enabled_events' => ['*']]);
            $this->assertJsonError($r, "webhook url $url", 400);
            $this->assertNotSame('webhook_endpoint_limit', $r->json('error.code'), $url);
        }
        $we = $this->api($this->test)->postJson('/api/v1/webhook_endpoints', ['url' => 'https://example.com/hook', 'enabled_events' => ['*']])->assertCreated()->json('id');
        $this->assertJsonError($this->api($this->test)->postJson("/api/v1/webhook_endpoints/{$we}", ['url' => 'https://internal.example.com/']), 'update to internal', 400);
        $this->assertJsonError($this->api($this->test)->postJson('/api/v1/webhook_endpoints', ['url' => 'https://example.com/h', 'enabled_events' => ['payment.nope']]), 'unknown event', 400);
    }

    public function test_refunds_and_invoices_at_the_edges(): void
    {
        $pay = $this->api($this->test)->postJson('/api/v1/payments', ['amount_jpy' => 5000, 'currency' => 'ETH'])->assertCreated()->json('id');
        $this->assertJsonError($this->api($this->test)->postJson("/api/v1/payments/{$pay}/refunds", ['amount_jpy' => 100, 'method' => 'bank_transfer']), 'refund unpaid', 422);
        $this->api($this->test)->postJson("/api/v1/test/payments/{$pay}/confirm")->assertOk();
        foreach ([[-1, 'negative'], [0, 'zero'], [5001, 'over'], [PHP_INT_MAX, 'max'], [1.5, 'fraction']] as [$amount, $name]) {
            $r = $this->api($this->test)->postJson("/api/v1/payments/{$pay}/refunds", ['amount_jpy' => $amount, 'method' => 'bank_transfer']);
            $this->assertJsonError($r, "refund [$name]");
            $this->assertGreaterThanOrEqual(400, $r->getStatusCode(), "refund [$name]");
        }
        $this->api($this->test)->postJson("/api/v1/payments/{$pay}/refunds", ['amount_jpy' => 3000, 'method' => 'bank_transfer'])->assertCreated();
        $this->assertJsonError($this->api($this->test)->postJson("/api/v1/payments/{$pay}/refunds", ['amount_jpy' => 2001, 'method' => 'bank_transfer']), 'over remaining');
        $this->api($this->test)->postJson("/api/v1/payments/{$pay}/refunds", ['amount_jpy' => 2000, 'method' => 'bank_transfer'])->assertCreated();

        $line = ['description' => 'a', 'quantity' => 1, 'unit_amount_jpy' => 1000];
        foreach ([
            'no lines' => [], 'empty lines' => ['lines' => []], 'zero qty' => ['lines' => [['quantity' => 0] + $line]],
            'negative price' => ['lines' => [['unit_amount_jpy' => -1] + $line]], 'huge total' => ['lines' => [['quantity' => 1000000, 'unit_amount_jpy' => PHP_INT_MAX] + $line]],
            'bad tax' => ['lines' => [['tax_rate' => 50] + $line]], 'too many lines' => ['lines' => array_fill(0, 101, $line)],
            'lines string' => ['lines' => 'x'], 'line not object' => ['lines' => ['x']], 'bad due' => ['lines' => [$line], 'due_date' => 'tomorrow'],
            'past due' => ['lines' => [$line], 'due_date' => '2000-01-01'], 'customer string' => ['customer' => 'x', 'lines' => [$line]],
        ] as $name => $body) {
            $r = $this->api($this->test)->postJson('/api/v1/invoices', $body + ['customer' => ['name' => '山田']]);
            $this->assertJsonError($r, "invoice [$name]", 400);
        }
    }

    public function test_wrong_methods_and_unknown_paths(): void
    {
        foreach ([['PUT', '/api/v1/payments'], ['PATCH', '/api/v1/payments/pay_x'], ['DELETE', '/api/v1/payments'], ['GET', '/api/v1/payments/pay_x/cancel'],
            ['DELETE', '/api/v1/refunds/RF-0001'], ['PUT', '/api/v1/account']] as [$method, $url]) {
            $this->assertJsonError($this->api($this->test)->json($method, $url), "$method $url", 405);
        }
        foreach (['/api/v1/nope', '/api/v1/', '/api/v1/payments/x/y/z', '/api/v1/test/payments/x/explode', '/api/v2/payments'] as $url) {
            $r = $this->api($this->test)->getJson($url);
            $this->assertContains($r->getStatusCode(), [404, 405], $url);
            if (str_starts_with($url, '/api/v1/')) {
                $this->assertJsonError($r, $url);
            }
        }
    }
}
