<?php

namespace Tests\Feature\Console;

use App\Models\AdminUser;
use App\Models\AgentUser;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\Payment;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_fills_every_screen_and_runs_once(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 10:00:00'));
        Storage::fake('local');
        config(['mail.default' => 'array']);
        $this->seed(MasterSeeder::class);
        $admin = AdminUser::create(['name' => 'super', 'email' => 'super@example.com', 'password' => 'correct-horse-42', 'role' => 'super']);

        $this->artisan('mp:demo-data', ['email' => 'owner@example.com'])->assertSuccessful();
        $this->assertSame('2026-12-09 10:00:00', now()->toDateTimeString());   // the clock is given back
        $this->assertGreaterThan(300, Payment::count());
        $this->assertTrue(FeeInvoice::where('status', 'unpaid')->exists());
        // nothing but the two password-setup mails for the given address
        $sent = collect(Mail::mailer()->getSymfonyTransport()->messages())->map(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertSame(['owner@example.com', 'owner@example.com'], $sent->all());
        $this->assertSame(6, Merchant::where('email', 'like', 'demo-%@example.com')->count());
        $this->artisan('mp:demo-data')->expectsOutputToContain('already')->assertSuccessful();
        $this->assertSame(6, Merchant::count());

        $merchant = MerchantUser::where('email', 'owner@example.com')->sole();
        $agent = AgentUser::where('email', 'owner@example.com')->sole();
        foreach ([['admin', $admin, '/admin'], ['merchant', $merchant, '/merchant'], ['agent', $agent, '/agent']] as [$guard, $user, $home]) {
            $this->crawl($guard, $user, $home);
        }
    }

    public function test_never_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('mp:demo-data')->assertFailed();
    }

    /** Opens every page reachable from the portal's home (GET links only) and expects no server error. */
    private function crawl(string $guard, $user, string $home): void
    {
        $seen = [];
        $shapes = [];
        $queue = [$home];
        while ($queue && count($seen) < 600) {
            $url = array_shift($queue);
            if (isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $res = $this->actingAs($user, $guard)->get($url);
            $this->assertLessThan(500, $res->getStatusCode(), "{$guard}: {$url} ".mb_substr(strip_tags((string) (($res->baseResponse->exception ?? null)?->getMessage() ?? '')), 0, 400));
            if (! str_contains((string) $res->headers->get('Content-Type'), 'text/html')) {
                continue;
            }
            preg_match_all('/href="([^"#]+)"/', (string) $res->getContent(), $m);
            foreach ($m[1] as $href) {
                $path = parse_url(html_entity_decode($href), PHP_URL_PATH);
                $query = parse_url(html_entity_decode($href), PHP_URL_QUERY);
                if (! $path || ! str_starts_with($path, $home) || str_contains($path, 'logout') || str_contains($path, '/sso')) {
                    continue;
                }
                // one page per list filter is enough
                $next = $path.($query && ! str_contains($query, 'page=') ? '?'.$query : '');
                // a few records per kind of page are enough
                $shape = preg_replace('#/[^/]*\d[^/]*#', '/{id}', $path);
                if (! isset($seen[$next]) && ! in_array($next, $queue, true) && ($shapes[$shape] = ($shapes[$shape] ?? 0) + 1) <= 3) {
                    $queue[] = $next;
                }
            }
        }
        $this->assertGreaterThan(20, count($seen), $guard);
        fwrite(STDERR, "{$guard}: ".count($seen)." pages\n");
    }
}
