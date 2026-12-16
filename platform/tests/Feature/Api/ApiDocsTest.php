<?php

namespace Tests\Feature\Api;

use App\Http\Api\Docs\ApiExamples;
use App\Http\Api\Docs\ApiReference;
use App\Http\Api\Docs\CodeSamples;
use App\Http\Api\OpenApiSpec;
use App\Http\Controllers\Public\ApiDocsController;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The single-page reference: public, complete, and every example agrees with openapi.json. */
class ApiDocsTest extends TestCase
{
    use ChecksSchema;

    private array $spec;

    protected function setUp(): void
    {
        parent::setUp();
        $this->spec = OpenApiSpec::build(ApiDocsController::base());
    }

    public function test_the_reference_is_one_public_page(): void
    {
        $this->get('/docs/api')->assertOk()->assertSee('みなペイ Crypto API リファレンス')->assertSee('/api/v1', false)
            ->assertSee('checkout_url')->assertSee('requires_currency')->assertSee('platform_fee_payer')->assertSee('invalid_api_key')
            ->assertSee('idempotency_conflict')->assertSee('MinaPay-Signature')->assertSee('constructEvent')->assertSee('openapi.json');
        // The old page addresses jump to their section.
        foreach (ApiDocsController::PAGES as $page => $anchor) {
            $this->get('/docs/api/'.$page)->assertStatus(301)->assertRedirect(route('docs.api').'#'.$anchor);
        }
        $this->get('/docs/api/terminal')->assertNotFound();
        $this->get('/docs/api/nope')->assertNotFound();
    }

    public function test_docs_cover_every_v1_route_and_event(): void
    {
        $html = html_entity_decode($this->get('/docs/api')->getContent());
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'api.v1.'));
        $this->assertGreaterThan(30, $routes->count());
        foreach ($routes as $r) {
            $path = '/'.preg_replace('#^api/#', '', $r->uri());
            foreach (array_diff($r->methods(), ['HEAD']) as $m) {
                $this->assertStringContainsString('>'.$m.'</span><code>'.$path.'</code>', $html, "{$m} {$path} is not documented");
            }
        }
        foreach (array_keys(WebhookEndpoint::EVENTS) as $type) {
            $this->assertStringContainsString('<code>'.$type.'</code>', $html);
        }
        // Every link inside the page points at a section that exists.
        preg_match_all('/href="#([^"]+)"/', $html, $m);
        preg_match_all('/id="([^"]+)"/', $html, $ids);
        $this->assertSame([], array_values(array_diff(array_unique($m[1]), $ids[1])), 'links to missing sections');
        // Section ids are unique.
        $this->assertSame(count($ids[1]), count(array_unique($ids[1])));
    }

    public function test_every_example_matches_openapi(): void
    {
        $base = ApiDocsController::base();
        $checked = 0;
        foreach (ApiReference::groups() as $g) {
            foreach ($g['items'] as $it) {
                if ($it['kind'] === 'object') {
                    $this->assertSame([], $this->check(['$ref' => '#/components/schemas/'.$it['schema']], ApiExamples::get($it['example'], $base), $it['id']));
                    $checked++;
                }
                if ($it['kind'] !== 'endpoint') {
                    continue;
                }
                $op = $this->spec['paths'][$it['path']][strtolower($it['method'])] ?? null;
                $this->assertNotNull($op, "{$it['method']} {$it['path']} is not in openapi.json");
                [$status, $example] = $it['response'];
                $this->assertArrayHasKey((string) $status, $op['responses'], "{$it['id']}: status {$status}");
                if ($example !== null) {
                    $schema = $op['responses'][(string) $status]['content']['application/json']['schema'];
                    $this->assertSame([], $this->check($schema, ApiExamples::get($example, $base), $it['id']));
                }
                // The request example only uses described parameters.
                if (! empty($it['sample']['body'])) {
                    $this->assertArrayHasKey('requestBody', $op, "{$it['id']} has a body example but no request body");
                    $this->assertSame([], $this->check($op['requestBody']['content']['application/json']['schema'], $it['sample']['body'], $it['id'].' body'));
                }
                $names = collect([...($this->spec['paths'][$it['path']]['parameters'] ?? []), ...($op['parameters'] ?? [])])
                    ->map(fn ($p) => isset($p['$ref']) ? $this->spec['components']['parameters'][basename($p['$ref'])]['name'] : $p['name'])->all();
                foreach (array_keys($it['sample']['query'] ?? []) as $q) {
                    $this->assertContains($q, $names, "{$it['id']}: query {$q} is not described");
                }
                $checked++;
            }
        }
        $this->assertGreaterThanOrEqual(45, $checked);
    }

    public function test_code_samples(): void
    {
        $s = ['method' => 'POST', 'route' => '/v1/payments/{id}/refunds', 'path' => ['id' => 'pay_1'], 'idem' => 'k-1',
            'body' => ['amount_jpy' => 5500, 'memo' => "it's", 'crypto' => ['currency' => 'BTC']], 'sdk' => ['refunds.create', ['{id}', '{body}', '{idem}'], 'refund']];
        $c = CodeSamples::for($s, 'https://api.minapay-crypto.com');
        $this->assertStringStartsWith('curl -X POST https://api.minapay-crypto.com/v1/payments/pay_1/refunds', $c['curl']);
        $this->assertStringContainsString('-H "Idempotency-Key: k-1"', $c['curl']);
        $this->assertStringContainsString("\"memo\": \"it'\\''s\"", $c['curl']);   // quote inside the shell's single quotes
        $this->assertStringContainsString("\$refund = \$mp->refunds->create('pay_1', [", $c['php']);
        $this->assertStringContainsString("'memo' => 'it\\'s',", $c['php']);
        $this->assertStringContainsString("['idempotency_key' => 'k-1']", $c['php']);
        $this->assertStringNotContainsString('base_url', $c['php']);
        $this->assertStringContainsString("const refund = await mp.refunds.create('pay_1', {", $c['node']);
        $this->assertStringContainsString("{ idempotencyKey: 'k-1' }", $c['node']);
        // A query string, and another base URL (staging) passed to the SDKs.
        $c = CodeSamples::for(['method' => 'GET', 'route' => '/v1/quote', 'query' => ['amount_jpy' => 5500, 'created[gte]' => '2026-12-01'], 'sdk' => ['quote', [5500], 'quote']], 'https://staging.example/api');
        $this->assertStringContainsString('"https://staging.example/api/v1/quote?amount_jpy=5500&created%5Bgte%5D=2026-12-01"', $c['curl']);
        $this->assertStringContainsString("['base_url' => 'https://staging.example/api']", $c['php']);
        $this->assertStringContainsString("{ baseUrl: 'https://staging.example/api' }", $c['node']);
        // Highlighting escapes HTML.
        $this->assertSame('<span class="k">&quot;a&quot;</span>: <span class="s">&quot;&lt;b&gt;&quot;</span>', CodeSamples::highlight('"a": "<b>"', 'json'));
    }
}
