<?php

namespace Tests\Feature\Portal;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\MerchantUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class ManualTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    /** Menu routes that need no manual item: the manual itself and the public terms pages. */
    private const NOT_IN_MANUAL = ['admin.manual', 'merchant.manual', 'agent.manual', 'terms.merchant', 'terms.agent'];

    /** @return array<int, array{0: string, 1: ?string, 2: array<int, string>, 3?: string, 4?: string}> */
    private function items(string $portal): array
    {
        return collect(config("manuals.{$portal}.secs"))->flatMap(fn ($s) => $s[1])->all();
    }

    public function test_every_manual_item_links_to_a_real_screen_and_has_its_screenshot(): void
    {
        $this->assertSame(['admin', 'merchant', 'agent'], array_keys(config('manuals')));
        foreach (array_keys(config('manuals')) as $portal) {
            foreach ($this->items($portal) as $item) {
                [$title, $route, $steps] = $item;
                $this->assertTrue($route === null || Route::has($route), "{$portal}: {$title} → {$route}");
                $this->assertNotEmpty($steps, "{$portal}: {$title} has no steps");
                $this->assertNotEmpty($item[3] ?? null, "{$portal}: {$title} has no screenshot");
                $this->assertFileExists(public_path("img/manual/{$portal}/{$item[3]}.webp"), "{$portal}: {$title}");
            }
        }
    }

    public function test_every_menu_screen_appears_in_the_manual(): void
    {
        foreach (config('menus') as $portal => $groups) {
            $covered = collect($this->items($portal))->pluck(1)->filter()->all();
            foreach ($groups as [, $entries]) {
                foreach ($entries as [$label, $route]) {
                    if (in_array($route, self::NOT_IN_MANUAL, true)) {
                        continue;
                    }
                    $this->assertContains($route, $covered, "{$portal}: menu「{$label}」({$route}) is missing from the manual");
                }
            }
        }
    }

    public function test_each_portal_renders_its_manual_with_screenshots(): void
    {
        $this->setUpMerchant();
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'viewer']);
        $this->actingAs($admin, 'admin')->get('/admin/manual')->assertOk()
            ->assertSee('Admin 管理画面 マニュアル')->assertSee('この画面を開く')->assertSee('端末アプリ配信')
            ->assertSee('img/manual/admin/dashboard.webp', false)->assertSee('loading="lazy"', false);

        $user = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'x', 'email' => 'm@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($user, 'merchant')->get('/merchant/manual')->assertOk()
            ->assertSee('キャッシュバック')->assertSee('API・開発者')->assertSee(config('operator.support_email'))
            ->assertSee('img/manual/merchant/wallets.webp', false);

        $agent = Agent::create(['code' => 'A-901', 'company' => 'X', 'representative' => 'X', 'email' => 'ag@example.com', 'phone' => '0', 'agent_rank_id' => AgentRank::first()->id, 'business_type' => 'corp']);
        $agentUser = AgentUser::create(['agent_id' => $agent->id, 'name' => 'y', 'email' => 'ag@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $this->actingAs($agentUser, 'agent')->get('/agent/manual')->assertOk()
            ->assertSee('代理店管理画面 マニュアル')->assertSee('出荷登録')->assertSee('img/manual/agent/stock.webp', false);
    }
}
