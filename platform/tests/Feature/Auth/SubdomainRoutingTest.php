<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Production layout: each portal on its own host, served at the root. */
class SubdomainRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Same values production gets from ADMIN_DOMAIN / MERCHANT_DOMAIN / AGENT_DOMAIN.
        // Set as config (not env vars: phpdotenv is shared by all tests in the process),
        // then register the routes again so they pick the hosts up.
        config(['portals.domains' => ['admin' => 'admin.example.test', 'merchant' => 'merchant.example.test', 'agent' => 'agent.example.test']]);
        $router = $this->app['router'];
        $router->setRoutes(new RouteCollection);
        Route::middleware('web')->group(base_path('routes/web.php'));
        $router->getRoutes()->refreshNameLookups();
        $router->getRoutes()->refreshActionLookups();
        $this->app['url']->setRoutes($router->getRoutes());
    }

    public function test_portals_are_served_on_their_own_hosts(): void
    {
        $this->assertSame(['admin.example.test', '/login'], [parse_url(route('admin.login'), PHP_URL_HOST), parse_url(route('admin.login'), PHP_URL_PATH)]);
        $this->assertSame(['merchant.example.test', '/login'], [parse_url(route('merchant.login'), PHP_URL_HOST), parse_url(route('merchant.login'), PHP_URL_PATH)]);
        $this->get('http://admin.example.test/login')->assertOk()->assertSee('Admin 管理画面');
        $this->get('http://merchant.example.test/login')->assertOk()->assertSee('加盟店管理画面');
        $this->get('http://merchant.example.test/')->assertRedirectContains('merchant.example.test')->assertRedirectContains('/login');
        $this->get('http://admin.example.test/')->assertRedirectContains('admin.example.test')->assertRedirectContains('/login');
        // An admin URL does not exist on the merchant host.
        $this->get('http://merchant.example.test/admin/login')->assertNotFound();
        $this->assertFalse(Route::has('merchant.staff.index'));
    }
}
