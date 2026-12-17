<?php

namespace Tests\Feature\Terminal;

use App\Models\AdminUser;
use App\Models\ApiKey;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\Terminal;
use App\Models\TerminalActivationKey;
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
 * Adversarial input against the terminal API and the customer payment pages (no login): whatever is
 * sent, nothing answers with a 5xx, and one merchant's terminal never sees another merchant's payments.
 */
class HostileTerminalAndCheckoutTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private const API = '/api/terminal/v1';

    private const PARAMS = ['activation_key', 'login', 'password', 'serial', 'app_version', 'amount_jpy', 'currency', 'description',
        'order_id', 'locale', 'status', 'limit', 'cursor', 'date', 'from', 'to', 'email', 'name', 'customer_name', 'customer_email',
        'amount', 'token', '_token', 'lang', 'accept_terms'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '店主', 'email' => 'owner@shop.example', 'password' => 'correct-horse-42']);
        Http::fake(['*' => Http::response([], 200)]);
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            public function resolve(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
    }

    private function token(string $serial = 'Z108-0001', string $login = 'M-0001'): string
    {
        Cache::flush();

        return $this->postJson(self::API.'/activate', [
            'activation_key' => TerminalActivationKey::issue($this->merchant->fresh()->code === $login ? $this->merchant : Merchant::where('code', $login)->first()),
            'login' => $login, 'password' => 'correct-horse-42', 'serial' => $serial, 'app_version' => '2.0.0',
        ])->assertCreated()->json('token');
    }

    private function assertNoServerError(TestResponse $r, string $what): void
    {
        $this->assertLessThan(500, $r->getStatusCode(), "$what → {$r->getStatusCode()} ".mb_substr((string) $r->getContent(), 0, 400));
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
        ];
    }

    /** @return list<array{string, string}> method and URI of the named routes */
    private function routes(string $prefix): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), $prefix)) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $out[] = [$method, '/'.ltrim($route->uri(), '/')];
                }
            }
        }
        $this->assertNotEmpty($out, $prefix);

        return $out;
    }

    public function test_terminal_api_survives_hostile_input(): void
    {
        $token = $this->token();
        $pay = $this->withToken($token)->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->assertCreated()->json('id');
        foreach ($this->routes('terminal.') as [$method, $uri]) {
            foreach (['@' => $pay, 'x' => 'x', 'long' => str_repeat('a', 3000), 'dots' => '..%2F..%2Fetc', 'sql' => "1' OR '1'='1", 'big' => '99999999999999999999'] as $name => $id) {
                $url = str_replace(['{id}', '{code}'], [$name === '@' ? $id : rawurlencode($id), '99999999999999999999'], $uri);
                foreach (self::garbage() as $g => $data) {
                    Cache::flush();
                    $r = $method === 'GET'
                        ? $this->withToken($token)->getJson($url.'?'.http_build_query($data))
                        : $this->withToken($token)->json($method, $url, $data);
                    $this->assertNoServerError($r, "$method $url [$g]");
                }
                if (! str_contains($uri, '{')) {
                    break;
                }
            }
            if ($uri === self::API.'/logout') {
                $token = $this->token();
            }
        }
        // Raw bodies that are not JSON.
        foreach (['{bad', '[1]', 'null', "\xff\xfe", str_repeat('[', 5000).str_repeat(']', 5000)] as $body) {
            Cache::flush();
            $r = $this->call('POST', self::API.'/payments', [], [], [], $this->transformHeadersToServerVars(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json', 'Content-Type' => 'application/json']), $body);
            $this->assertNoServerError(TestResponse::fromBaseResponse($r), 'raw body');
        }
    }

    public function test_terminal_amounts_and_tokens(): void
    {
        $token = $this->token();
        foreach ([true, -1, 0, 1.5, [1000], PHP_INT_MAX, 'abc', null] as $amount) {
            $r = $this->withToken($token)->postJson(self::API.'/payments', ['amount_jpy' => $amount, 'currency' => 'ETH']);
            $this->assertSame(422, $r->getStatusCode(), json_encode($amount).' '.$r->getContent());
        }
        foreach (['', 'x', str_repeat('a', 5000), substr($token, 0, -1), $token.'x', strtoupper($token), "{$token}\0"] as $bad) {
            Cache::flush();
            $this->assertSame(401, $this->flushHeaders()->withToken($bad)->getJson(self::API.'/config')->getStatusCode(), 'token '.mb_substr($bad, 0, 20));
        }
        // A merchant API key is not a terminal token, and a terminal token is not an API key.
        $apiKey = ApiKey::issue($this->merchant, null, false)[1];
        $this->assertSame(401, $this->flushHeaders()->withToken($apiKey)->getJson(self::API.'/config')->getStatusCode());
        $this->assertSame(401, $this->flushHeaders()->withToken($token)->getJson('/api/v1/account')->getStatusCode());
    }

    public function test_activation_rejects_tricks_without_saying_why(): void
    {
        $key = TerminalActivationKey::issue($this->merchant);
        foreach ([
            ['login' => 'M-0001', 'password' => 'wrong'], ['login' => "M-0001' OR '1'='1", 'password' => 'x'], ['login' => 'M-0001', 'password' => ['correct-horse-42']], ['login' => ['M-0001'], 'password' => 'correct-horse-42'],
        ] as $i => $creds) {
            Cache::flush();
            $r = $this->postJson(self::API.'/activate', ['activation_key' => $key, 'serial' => 'Z108-9', 'app_version' => '1'] + $creds);
            $this->assertContains($r->getStatusCode(), [422], "#$i ".$r->getContent());
        }
        Cache::flush();
        $r = $this->postJson(self::API.'/activate', ['activation_key' => str_repeat('A', 32), 'login' => 'M-0001', 'password' => 'correct-horse-42', 'serial' => 'Z108-9']);
        $r->assertStatus(422)->assertJsonPath('error.code', 'activation_failed');
        // The key still works afterwards: failed tries did not burn it.
        Cache::flush();
        $this->postJson(self::API.'/activate', ['activation_key' => $key, 'login' => 'M-0001', 'password' => 'correct-horse-42', 'serial' => 'Z108-9'])->assertCreated();
        // …but only once.
        Cache::flush();
        $this->postJson(self::API.'/activate', ['activation_key' => $key, 'login' => 'M-0001', 'password' => 'correct-horse-42', 'serial' => 'Z108-10'])->assertStatus(422);
        // Brute force is throttled.
        Cache::flush();
        $codes = [];
        foreach (range(1, 8) as $i) {
            $codes[] = $this->postJson(self::API.'/activate', ['activation_key' => 'K'.$i, 'login' => 'M-0001', 'password' => 'x', 'serial' => 'S'])->getStatusCode();
        }
        $this->assertContains(429, $codes);
    }

    public function test_terminals_only_see_their_own_merchant(): void
    {
        $mine = $this->token();
        $pay = $this->withToken($mine)->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->assertCreated()->json('id');
        $other = $this->merchant->replicate(['code'])->fill(['code' => 'M-0002', 'email' => 'other@example.com']);
        $other->save();
        MerchantUser::create(['merchant_id' => $other->id, 'name' => '他店', 'email' => 'owner2@shop.example', 'password' => 'correct-horse-42']);
        $theirs = $this->token('Z108-0002', 'M-0002');
        Cache::flush();
        $this->withToken($theirs)->getJson(self::API."/payments/{$pay}")->assertNotFound();
        $this->withToken($theirs)->postJson(self::API."/payments/{$pay}/cancel")->assertNotFound();
        $this->assertSame([], $this->withToken($theirs)->getJson(self::API.'/payments')->assertOk()->json('data'));
        // The same serial cannot be taken over by another merchant while it is active.
        Cache::flush();
        $this->postJson(self::API.'/activate', ['activation_key' => TerminalActivationKey::issue($other), 'login' => 'M-0002',
            'password' => 'correct-horse-42', 'serial' => 'Z108-0001'])->assertStatus(409)->assertJsonPath('error.code', 'terminal_in_use');
    }

    public function test_retired_terminal_is_cut_off_and_cannot_be_activated_again(): void
    {
        $token = $this->token();
        $terminal = Terminal::where('serial', 'Z108-0001')->first();
        $viewer = AdminUser::create(['name' => '閲覧', 'email' => 'viewer@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $admin = AdminUser::create(['name' => '運営', 'email' => 'admin@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);

        $this->actingAs($viewer, 'admin')->post("/admin/terminals/{$terminal->id}/retire", ['reason' => '故障'])->assertForbidden();
        $this->actingAs($admin, 'admin')->post("/admin/terminals/{$terminal->id}/retire")->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'admin')->post("/admin/terminals/{$terminal->id}/retire", ['reason' => '水没のため廃棄'])->assertRedirect();
        $this->assertSame('retired', $terminal->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'terminal.retired', 'reason' => '水没のため廃棄']);
        $this->actingAs($admin, 'admin')->post("/admin/terminals/{$terminal->id}/retire", ['reason' => '二重'])->assertStatus(409);
        $this->actingAs($admin, 'admin')->get("/admin/terminals/{$terminal->id}")->assertOk()->assertSee('廃棄済み')->assertDontSee('廃棄にする');

        // The old token stops working at once, and the serial cannot be activated again by anyone.
        Cache::flush();
        $this->flushHeaders()->withToken($token)->getJson(self::API.'/payments')->assertUnauthorized();
        Cache::flush();
        $this->flushHeaders()->postJson(self::API.'/activate', ['activation_key' => TerminalActivationKey::issue($this->merchant), 'login' => 'M-0001',
            'password' => 'correct-horse-42', 'serial' => 'Z108-0001'])->assertStatus(409)->assertJsonPath('error.code', 'terminal_retired');
        $this->assertSame('retired', $terminal->fresh()->status);
    }

    public function test_customer_pages_survive_hostile_input(): void
    {
        $key = ApiKey::issue($this->merchant, null, false)[1];
        $api = fn () => $this->flushHeaders()->withHeaders(['Authorization' => "Bearer {$key}", 'Accept' => 'application/json']);
        $pay = $api()->postJson('/api/v1/payments', ['amount_jpy' => 1000])->assertCreated()->json('id');
        $link = $api()->postJson('/api/v1/payment_links', ['amount_jpy' => 1200, 'description' => 'x'])->assertCreated()->json('url');
        $inv = $api()->postJson('/api/v1/invoices', ['customer' => ['name' => '山田', 'email' => 'c@example.com'], 'due_date' => '2026-12-20',
            'lines' => [['description' => 'a', 'quantity' => 1, 'unit_amount_jpy' => 1000, 'tax_rate' => '10']], 'send' => false])->assertCreated();
        $tokens = ['{payment}' => $pay, '{token}' => basename((string) parse_url($link, PHP_URL_PATH)), '{button}' => 'x', '{action}' => 'confirm'];
        $this->flushHeaders();
        foreach ($this->routes('pay.') as [$method, $uri]) {
            foreach (['real' => null, 'x' => 'x', 'long' => str_repeat('a', 3000), 'sql' => "1' OR '1'='1", 'emoji' => '😀', 'dots' => '..'] as $name => $id) {
                $url = str_replace(array_keys($tokens), $id === null ? array_values($tokens) : array_fill(0, count($tokens), rawurlencode($id)), $uri);
                foreach (self::garbage() as $g => $data) {
                    Cache::flush();
                    $r = $method === 'GET' ? $this->get($url.'?'.http_build_query($data)) : $this->post($url, $data);
                    $this->assertNoServerError($r, "$method $url [$g]");
                    $r = $method === 'GET' ? $this->getJson($url.'?'.http_build_query($data)) : $this->postJson($url, $data);
                    $this->assertNoServerError($r, "$method $url json [$g]");
                }
                if (! str_contains($uri, '{')) {
                    break;
                }
            }
        }
        $this->assertNotNull($inv->json('id'));
    }

    public function test_choosing_a_currency_cannot_be_abused(): void
    {
        $key = ApiKey::issue($this->merchant, null, false)[1];
        $pay = $this->withHeaders(['Authorization' => "Bearer {$key}", 'Accept' => 'application/json'])
            ->postJson('/api/v1/payments', ['amount_jpy' => 1000])->assertCreated()->json('id');
        $this->flushHeaders();
        foreach (['DOGE', 'eth', '', 'ETH ', 'BTC,ETH', 'JPYC\0', str_repeat('E', 500)] as $c) {
            Cache::flush();
            $this->assertNoServerError($this->post(route('pay.currency', $pay), ['currency' => $c]), "currency $c");
        }
        Cache::flush();
        $this->assertNoServerError($this->post(route('pay.currency', $pay), ['currency' => ['ETH']]), 'currency array');
        // Test actions on a test payment work; nothing lets a customer page confirm a live payment.
        $live = ApiKey::issue($this->merchant, null)[1];
        $livePay = $this->withHeaders(['Authorization' => "Bearer {$live}", 'Accept' => 'application/json'])
            ->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->assertCreated()->json('id');
        $this->flushHeaders();
        foreach (['detect', 'underpay', 'confirm', 'expire', 'delay'] as $action) {
            Cache::flush();
            $r = $this->post(route('pay.test', [$livePay, $action]));
            $this->assertContains($r->getStatusCode(), [403, 404], "live $action ".$r->getStatusCode());
        }
        $this->assertSame('awaiting_payment', $this->withHeaders(['Authorization' => "Bearer {$live}", 'Accept' => 'application/json'])
            ->getJson("/api/v1/payments/{$livePay}")->json('status'));
    }
}
