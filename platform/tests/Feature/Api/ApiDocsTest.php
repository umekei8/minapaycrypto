<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\Public\ApiDocsController;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    public function test_every_page_is_public(): void
    {
        $this->get('/docs/api')->assertOk()->assertSee('API 概要')->assertSee('/api/v1')->assertSee('checkout_url');
        foreach (array_keys(ApiDocsController::PAGES) as $page) {
            $this->get('/docs/api/'.$page)->assertOk()->assertSee(ApiDocsController::PAGES[$page]);
        }
        $this->get('/docs/api/payments')->assertSee('requires_currency')->assertSee('platform_fee_payer')->assertSee('refund_status');
        $this->get('/docs/api/errors')->assertSee('invalid_api_key')->assertSee('idempotency_conflict')
            ->assertSee('idempotency_key_in_use')->assertSee('method_not_allowed')->assertSee('internal_error');
        $this->get('/docs/api/webhooks')->assertSee('MinaPay-Signature')->assertSee('hash_hmac');
        $this->get('/docs/api/terminal')->assertNotFound();
        $this->get('/docs/api/nope')->assertNotFound();
    }

    public function test_docs_cover_every_v1_route_and_event(): void
    {
        $html = collect(array_keys(ApiDocsController::PAGES))->map(fn ($p) => $this->get('/docs/api/'.$p)->getContent())->implode("\n");
        $html = html_entity_decode($html);
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'api.v1.'));
        $this->assertGreaterThan(30, $routes->count());
        foreach ($routes as $r) {
            $path = '/'.preg_replace('#^api/#', '', $r->uri());
            foreach (array_diff($r->methods(), ['HEAD']) as $m) {
                $this->assertStringContainsString('>'.$m.'</span><code>'.$path.'</code>', $html, "{$m} {$path} is not documented");
            }
        }
        foreach (array_keys(WebhookEndpoint::EVENTS) as $type) {
            $this->assertStringContainsString($type, $html);
        }
    }
}
