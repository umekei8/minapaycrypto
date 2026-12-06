<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_root_redirects_to_merchant_login(): void
    {
        $this->get('/')->assertRedirect('/merchant/login');
    }

    public function test_login_pages_render(): void
    {
        foreach (['admin', 'merchant', 'agent'] as $p) {
            $this->get("/$p/login")->assertOk()->assertSee('パスワード');
        }
    }
}
