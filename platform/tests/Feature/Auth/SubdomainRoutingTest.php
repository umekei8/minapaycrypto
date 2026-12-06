<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Production layout: each portal on its own host, served at the root. */
class SubdomainRoutingTest extends TestCase
{
    use RefreshDatabase;

    private const ENV = ['ADMIN_DOMAIN' => 'admin.example.test', 'MERCHANT_DOMAIN' => 'merchant.example.test', 'AGENT_DOMAIN' => 'agent.example.test'];

    public function createApplication()
    {
        foreach (self::ENV as $k => $v) {
            $_ENV[$k] = $_SERVER[$k] = $v;
        }

        return parent::createApplication();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach (array_keys(self::ENV) as $k) {
            unset($_ENV[$k], $_SERVER[$k]);
        }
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
    }
}
