<?php

namespace Tests\Feature\Api;

use App\Models\ApiKey;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/** The published OpenAPI document covers every route and matches what the API really returns. */
class OpenApiTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private array $spec;

    private string $test;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->test = ApiKey::issue($this->merchant, null, false)[1];
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            public function resolve(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
        Http::fake(fn () => Http::response('ok', 200));
        Mail::fake();
        $this->spec = $this->get('/docs/api/openapi.json')->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')->json();
    }

    private function api(): static
    {
        return $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$this->test, 'Accept' => 'application/json']);
    }

    public function test_every_route_is_described(): void
    {
        $this->assertSame('3.1.0', $this->spec['openapi']);
        $this->assertSame('http://localhost:8000/api', $this->spec['servers'][0]['url']);
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'api.v1.'));
        $described = 0;
        foreach ($routes as $r) {
            $path = '/'.preg_replace('#^api/#', '', $r->uri());
            foreach (array_diff($r->methods(), ['HEAD']) as $m) {
                $this->assertArrayHasKey(strtolower($m), $this->spec['paths'][$path] ?? [], "{$m} {$path} is not in openapi.json");
                $described++;
            }
        }
        $ops = collect($this->spec['paths'])->sum(fn ($p) => count(array_diff_key($p, ['parameters' => 1])));
        $this->assertSame($described, $ops, 'openapi.json describes a route that does not exist');
        $ids = collect($this->spec['paths'])->flatMap(fn ($p) => array_column(array_diff_key($p, ['parameters' => 1]), 'operationId'));
        $this->assertSame($ids->count(), $ids->unique()->count());
        $this->assertCount(count(WebhookEndpoint::EVENTS), $this->spec['webhooks']);
        $this->get('/docs/api/overview')->assertSee('openapi.json');
    }

    public function test_responses_match_the_schemas(): void
    {
        $pay = $this->api()->postJson('/api/v1/payments', ['amount_jpy' => 5500, 'currency' => 'BTC', 'order_id' => 'o-1', 'metadata' => ['a' => 'b'],
            'success_url' => 'https://shop.example.com/ok', 'customer_email' => 'buyer@example.com'])->assertCreated();
        $this->conforms('Payment', $pay->json());
        $id = $pay->json('id');
        $this->conforms('Payment', $this->api()->postJson("/api/v1/test/payments/{$id}/confirm")->assertOk()->json());
        $this->conforms('Payment', $this->api()->getJson("/api/v1/payments/{$id}")->assertOk()->json());
        $this->conforms('list:Payment', $this->api()->getJson('/api/v1/payments')->assertOk()->json());
        $open = $this->api()->postJson('/api/v1/payments', ['amount_jpy' => 100])->json('id');
        $this->conforms('Payment', $this->api()->getJson("/api/v1/payments/{$open}")->json());
        $this->conforms('Payment', $this->api()->postJson("/api/v1/payments/{$open}", ['currency' => 'XRP', 'metadata' => ['x' => '1']])->assertOk()->json());

        $refund = $this->api()->postJson("/api/v1/payments/{$id}/refunds", ['amount_jpy' => 500, 'method' => 'crypto',
            'crypto' => ['currency' => 'BTC', 'amount' => '0.00003', 'to_address' => 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq']])->assertCreated()->json();
        $this->conforms('Refund', $refund);
        $this->conforms('list:Refund', $this->api()->getJson('/api/v1/refunds')->json());

        $link = $this->api()->postJson('/api/v1/payment_links', ['amount_jpy' => 3000, 'description' => 'Tシャツ', 'customer_name' => '山田', 'customer_email' => 'b@example.com'])->assertCreated()->json();
        $this->conforms('PaymentLink', $link);
        $this->conforms('PaymentLink', $this->api()->getJson('/api/v1/payment_links/'.$link['id'])->json());

        $inv = $this->api()->postJson('/api/v1/invoices', ['send' => true, 'customer' => ['name' => '株式会社サンプル', 'email' => 'billing@example.com'],
            'due_date' => '2026-12-31', 'lines' => [['description' => '保守', 'quantity' => 2, 'unit_amount_jpy' => 10000, 'tax_rate' => '10']]])->assertCreated()->json();
        $this->conforms('Invoice', $inv);
        $draft = $this->api()->postJson('/api/v1/invoices', ['customer' => ['name' => 'A', 'email' => 'a@example.com'], 'due_date' => '2026-12-31',
            'lines' => [['description' => 'x', 'quantity' => 1, 'unit_amount_jpy' => 100, 'tax_rate' => '10']]])->json('id');
        $this->conforms('Deleted', $this->api()->deleteJson('/api/v1/invoices/'.$draft)->assertOk()->json());

        $we = $this->api()->postJson('/api/v1/webhook_endpoints', ['url' => 'https://shop.example.com/h', 'enabled_events' => ['*']])->assertCreated()->json();
        $this->conforms('WebhookEndpoint', $we);
        $this->api()->postJson('/api/v1/payments', ['amount_jpy' => 100])->assertCreated();
        $this->conforms('list:WebhookDelivery', $this->api()->getJson('/api/v1/webhook_endpoints/'.$we['id'].'/deliveries')->json());
        $events = $this->api()->getJson('/api/v1/events')->assertOk()->json();
        $this->conforms('list:Event', $events);

        $this->conforms('Quote', $this->api()->getJson('/api/v1/quote?amount_jpy=1000')->assertOk()->json());
        $this->conforms('ReportSummary', $this->api()->getJson('/api/v1/reports/summary?from=2026-12-01&to=2026-12-31&group_by=day')->assertOk()->json());
        $this->conforms('Account', $this->api()->getJson('/api/v1/account')->assertOk()->json());
        $this->conforms('RateSet', $this->api()->getJson('/api/v1/rates')->assertOk()->json());
        $this->conforms('Error', $this->api()->postJson('/api/v1/payments', ['amount_jpy' => 0])->assertStatus(400)->json());
    }

    // ── A small JSON Schema check: types, enums, required keys, and no undeclared keys ──

    private function conforms(string $name, mixed $data): void
    {
        $schema = str_starts_with($name, 'list:')
            ? ['type' => 'object', 'properties' => ['object' => ['const' => 'list'], 'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/'.substr($name, 5)]],
                'has_more' => ['type' => 'boolean'], 'url' => ['type' => 'string']]]
            : ['$ref' => '#/components/schemas/'.$name];
        $errors = $this->check($schema, $data, $name);
        $this->assertSame([], $errors, "{$name} does not match openapi.json");
    }

    private function check(array $s, mixed $v, string $at): array
    {
        if (isset($s['$ref'])) {
            return $this->check($this->spec['components']['schemas'][substr($s['$ref'], strlen('#/components/schemas/'))], $v, $at);
        }
        if (isset($s['oneOf'])) {
            foreach ($s['oneOf'] as $alt) {
                if (! $this->check($alt, $v, $at)) {
                    return [];
                }
            }

            return ["{$at}: matches none of oneOf (".implode('; ', array_map(fn ($alt) => implode(', ', $this->check($alt, $v, '')), $s['oneOf'])).')'];
        }
        if (array_key_exists('const', $s)) {
            return $v === $s['const'] ? [] : ["{$at}: expected ".json_encode($s['const'])];
        }
        if (isset($s['enum']) && ! in_array($v, $s['enum'], true)) {
            return ["{$at}: ".json_encode($v).' is not in the enum'];
        }
        $types = (array) ($s['type'] ?? []);
        if ($types && ! in_array($this->typeOf($v), $types, true) && ! ($this->typeOf($v) === 'integer' && in_array('number', $types, true))
            && ! ($v === [] && in_array('object', $types, true))) {
            return ["{$at}: is ".$this->typeOf($v).', expected '.implode('|', $types)];
        }
        $errors = [];
        if (is_array($v) && array_is_list($v) && $v !== [] && isset($s['items'])) {
            foreach ($v as $i => $item) {
                $errors = [...$errors, ...$this->check($s['items'], $item, "{$at}[{$i}]")];
            }
        } elseif (is_array($v) && ! array_is_list($v)) {
            foreach ($s['required'] ?? [] as $k) {
                if (! array_key_exists($k, $v)) {
                    $errors[] = "{$at}.{$k}: required but missing";
                }
            }
            foreach ($v as $k => $item) {
                if (isset($s['properties'][$k])) {
                    $errors = [...$errors, ...$this->check($s['properties'][$k], $item, "{$at}.{$k}")];
                } elseif (isset($s['additionalProperties']) && is_array($s['additionalProperties'])) {
                    $errors = [...$errors, ...$this->check($s['additionalProperties'], $item, "{$at}.{$k}")];
                } elseif (isset($s['properties'])) {
                    $errors[] = "{$at}.{$k}: not described";
                }
            }
        }

        return $errors;
    }

    private function typeOf(mixed $v): string
    {
        return match (true) {
            $v === null => 'null', is_bool($v) => 'boolean', is_int($v) => 'integer', is_float($v) => 'number', is_string($v) => 'string',
            is_array($v) && array_is_list($v) => 'array', default => 'object',
        };
    }
}
