<?php

namespace Tests\Feature\Delivery;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\Merchant;
use App\Models\MerchantUser;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Every role-restricted admin route refuses the other roles; menus and routes agree. */
class AdminRolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);   // hermetic: no chain, rate or webhook calls
    }

    private const ROLES = ['super', 'admin', 'reviewer', 'accounting', 'viewer'];

    /** Routes a staff member uses on their own account, open to every role. */
    private const OWN_ACCOUNT = ['admin.logout', 'admin.security.totp.start', 'admin.security.totp.confirm', 'admin.security.totp.disable',
        'admin.security.backup', 'admin.security.password', 'admin.security.off', 'admin.security.on'];

    /** @return array<string, list<string>> route name => allowed roles, for admin routes behind admin.role */
    private function restricted(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $r) {
            if (! str_starts_with((string) $r->getName(), 'admin.')) {
                continue;
            }
            foreach ($r->gatherMiddleware() as $m) {
                if (is_string($m) && str_starts_with($m, 'admin.role:')) {
                    $out[$r->getName()] = explode(',', substr($m, strlen('admin.role:')));
                }
            }
        }

        return $out;
    }

    /** A URL for the route with a value that satisfies each parameter's pattern. */
    private function url(RoutingRoute $r): string
    {
        $uri = $r->uri();
        foreach ($r->parameterNames() as $p) {
            $re = $r->wheres[$p] ?? null;
            $value = '1';
            if ($re !== null) {
                foreach (['1', '2026-12-01', explode('|', $re)[0], 'abc'] as $try) {
                    if (preg_match('#^(?:'.$re.')$#', $try)) {
                        $value = $try;
                        break;
                    }
                }
            }
            $uri = preg_replace('#\{'.$p.'\??\}#', $value, $uri);
        }

        return '/'.ltrim($uri, '/');
    }

    private function staff(string $role): AdminUser
    {
        return AdminUser::create(['name' => $role, 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    /** 権限指定のある管理画面のURL（閲覧・更新すべて）は、許可されていない権限の担当者には403になる */
    public function test_every_restricted_route_refuses_the_other_roles(): void
    {
        // Resolve every route parameter to a placeholder so the role check, not a missing record, answers.
        foreach (Route::getRoutes() as $r) {
            foreach ($r->parameterNames() as $p) {
                Route::bind($p, fn () => new AdminUser);
            }
        }
        $staff = array_combine(self::ROLES, array_map(fn ($r) => $this->staff($r), self::ROLES));
        $checked = 0;
        foreach ($this->restricted() as $name => $allowed) {
            $route = Route::getRoutes()->getByName($name);
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            foreach (array_diff(self::ROLES, $allowed) as $role) {
                $res = $this->actingAs($staff[$role], 'admin')->call($method, $this->url($route));
                $this->assertSame(403, $res->getStatusCode(), "{$role} on {$method} {$name}");
                $checked++;
            }
        }
        $this->assertGreaterThan(200, $checked);
    }

    /** 閲覧のみの担当者は、自分のセキュリティ設定以外の登録・変更・削除の操作をすべて行えない */
    public function test_viewers_cannot_change_anything(): void
    {
        $restricted = $this->restricted();
        foreach (Route::getRoutes() as $r) {
            $name = (string) $r->getName();
            if (! str_starts_with($name, 'admin.') || ! array_diff($r->methods(), ['GET', 'HEAD']) || in_array($name, self::OWN_ACCOUNT, true)
                || in_array($name, ['admin.login.attempt', 'admin.two-factor.verify', 'admin.two-factor.resend', 'admin.password.email', 'admin.password.update'], true)) {
                continue;
            }
            $this->assertArrayHasKey($name, $restricted, "{$name} changes data but has no role restriction");
            $this->assertNotContains('viewer', $restricted[$name], $name);
        }
    }

    /** サイドメニューの権限指定と、実際のURLの権限指定が一致している（表示されるのに開けない／隠れているのに開ける、がない） */
    public function test_menu_roles_match_route_roles(): void
    {
        $restricted = $this->restricted();
        foreach (config('menus.admin') as [, $items]) {
            foreach ($items as $item) {
                [$label, $route] = $item;
                $menuRoles = $item[3] ?? self::ROLES;
                $routeRoles = $restricted[$route] ?? self::ROLES;
                sort($menuRoles);
                sort($routeRoles);
                $this->assertSame($routeRoles, $menuRoles, "{$label} ({$route})");
            }
        }
    }

    /** 管理画面の全メニューを各権限で開き、許可された画面は表示でき、許可されていない画面は403になる */
    public function test_each_role_opens_exactly_its_menu_screens(): void
    {
        $this->seed(MasterSeeder::class);
        $restricted = $this->restricted();
        foreach (self::ROLES as $role) {
            $user = $this->staff($role);
            foreach (config('menus.admin') as [, $items]) {
                foreach ($items as $item) {
                    $allowed = in_array($role, $restricted[$item[1]] ?? self::ROLES, true);
                    $res = $this->actingAs($user, 'admin')->get(route($item[1]));
                    $this->assertSame($allowed ? 200 : 403, $res->getStatusCode(), "{$role} on {$item[1]}");
                }
            }
        }
    }

    /** 加盟店・代理店のログインでは管理画面のURLを開けない（ログイン画面へ戻される） */
    public function test_merchant_and_agent_sessions_do_not_open_admin_pages(): void
    {
        $this->seed(MasterSeeder::class);
        $m = Merchant::create(['code' => 'M-0001', 'business_type' => 'corp', 'company' => 'x', 'store_name' => 'x', 'industry' => 'retail',
            'usage' => 'terminal', 'representative' => 'x', 'email' => 'm@example.com', 'phone' => '03', 'enabled_currencies' => ['BTC']]);
        $mu = MerchantUser::create(['merchant_id' => $m->id, 'name' => 'x', 'email' => 'm@example.com', 'password' => 'correct-horse-42']);
        $a = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::firstOrFail()->id, 'business_type' => 'corp', 'company' => 'x',
            'representative' => 'x', 'email' => 'a@example.com', 'phone' => '03']);
        $au = AgentUser::create(['agent_id' => $a->id, 'name' => 'x', 'email' => 'a@example.com', 'password' => 'correct-horse-42']);
        foreach (['/admin', '/admin/merchants', '/admin/payments.csv', '/admin/staff', '/admin/cashback'] as $url) {
            $this->actingAs($mu, 'merchant')->get($url)->assertRedirect('/admin/login');
            $this->actingAs($au, 'agent')->get($url)->assertRedirect('/admin/login');
        }
    }
}
