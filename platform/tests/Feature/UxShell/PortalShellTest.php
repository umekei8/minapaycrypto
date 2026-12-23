<?php

namespace Tests\Feature\UxShell;

use App\Models\AdminUser;
use App\Models\Merchant;
use App\Models\MerchantUser;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The page frame of the portals: the phone menu button, the portal name in the top bar, the application pages. */
class PortalShellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
    }

    private function merchantUser(): MerchantUser
    {
        $m = Merchant::create([
            'code' => 'M-0001', 'business_type' => 'corp', 'company' => 'Acme', 'store_name' => 'Acme Store', 'industry' => 'retail',
            'usage' => 'both', 'representative' => 'Smith', 'email' => 'shop@example.com', 'phone' => '03-0000-0000', 'enabled_currencies' => ['BTC'],
        ]);

        return MerchantUser::create(['merchant_id' => $m->id, 'name' => 'Smith', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
    }

    public function test_portal_pages_have_a_menu_button_tied_to_the_side_menu(): void
    {
        $html = $this->actingAs($this->merchantUser(), 'merchant')->get('/merchant')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<button type="button" class="menubtn" data-menu-toggle aria-controls="side" aria-expanded="false" aria-label="メニューを開く">#u', $html);
        $this->assertStringContainsString('<nav class="side" id="side" aria-label="メニュー">', $html);
        $this->assertStringContainsString('data-menu-close hidden', $html);
        // The drawer only folds away when scripts run; without them the menu stays visible.
        $this->assertStringContainsString("document.documentElement.classList.add('js')", $html);
        // Which portal this is, coloured, in the sticky top bar.
        $this->assertMatchesRegularExpression('#<header class="top">.*class="hint tportal tportal-merchant">加盟店管理画面</span>.*</header>#su', $html);
    }

    public function test_the_admin_portal_has_the_menu_button_too(): void
    {
        $admin = AdminUser::create(['name' => '運営', 'email' => 'super@example.com', 'password' => 'correct-horse-42', 'role' => 'super']);
        $this->actingAs($admin, 'admin')->get('/admin')->assertOk()
            ->assertSee('data-menu-toggle', false)->assertSee('tportal-admin', false)->assertSee('id="side"', false);
    }

    public function test_flash_messages_are_rendered_before_the_page_content(): void
    {
        $html = $this->actingAs($this->merchantUser(), 'merchant')->withSession(['status' => '保存しました。'])->get('/merchant')->assertOk()->getContent();
        $this->assertGreaterThan(strpos($html, '<h1>'), strpos($html, '保存しました。'));
        $this->assertLessThan(strpos($html, '</main>'), strpos($html, '保存しました。'));
    }

    public function test_application_pages_name_the_service_not_a_portal(): void
    {
        foreach (['/merchant/apply', '/agent/apply'] as $url) {
            $res = $this->get($url)->assertOk();
            preg_match('#<header class="top">(.*?)</header>#s', $res->getContent(), $m);
            $this->assertStringContainsString('みなペイ Crypto お申込み', $m[1], $url);
            $this->assertStringNotContainsString('管理画面', $m[1], $url);
            $this->assertStringNotContainsString('data-menu-toggle', $m[1], $url);
        }
    }

    public function test_login_pages_keep_the_portal_name(): void
    {
        $this->get('/merchant/login')->assertOk()->assertSee('加盟店管理画面')->assertDontSee('data-menu-toggle', false);
    }
}
