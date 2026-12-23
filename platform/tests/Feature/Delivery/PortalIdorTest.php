<?php

namespace Tests\Feature\Delivery;

use App\Models\AdminUser;
use App\Models\AgentChangeRequest;
use App\Models\AgentJoinFee;
use App\Models\AgentSettlement;
use App\Models\AgentUser;
use App\Models\ApiKey;
use App\Models\BusinessCardOrder;
use App\Models\FeeInvoice;
use App\Models\MerchantChangeRequest;
use App\Models\MerchantInitialFee;
use App\Models\MerchantInvoice;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\PaymentButton;
use App\Models\PaymentLink;
use App\Models\Refund;
use App\Models\Terminal;
use App\Models\TerminalOrder;
use App\Models\TerminalShipment;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Database\Seeders\MasterSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * IDOR sweep: with the demo data (several merchants and agents), every portal URL that takes a record id is
 * called with another account's record, by every method, and must answer 403 or 404 without changing it.
 */
class PortalIdorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);   // hermetic: no chain, rate or webhook calls
        $this->travelTo(Carbon::parse('2026-12-09 10:00:00'));
        Storage::fake('local');
        config(['mail.default' => 'array']);
        $this->seed(MasterSeeder::class);
        AdminUser::create(['name' => 'super', 'email' => 'super@example.com', 'password' => 'correct-horse-42', 'role' => 'super']);
        $this->artisan('mp:demo-data', ['email' => 'owner@example.com'])->assertSuccessful();
    }

    /**
     * Route parameter => [model, owner column]; for "invoice" the model depends on the route.
     *
     * @return array<string, array{0: class-string<Model>, 1: string}>
     */
    private function merchantParams(string $route): array
    {
        return [
            'payment' => [Payment::class, 'merchant_id'], 'refund' => [Refund::class, 'merchant_id'], 'link' => [PaymentLink::class, 'merchant_id'],
            'button' => [PaymentButton::class, 'merchant_id'], 'terminal' => [Terminal::class, 'merchant_id'],
            'invoice' => str_starts_with($route, 'merchant.fee-invoices.') ? [FeeInvoice::class, 'merchant_id'] : [MerchantInvoice::class, 'merchant_id'],
            'endpoint' => [WebhookEndpoint::class, 'merchant_id'], 'key' => [ApiKey::class, 'merchant_id'], 'change' => [MerchantChangeRequest::class, 'merchant_id'],
            'fee' => [MerchantInitialFee::class, 'merchant_id'],
        ];
    }

    private function agentParams(): array
    {
        return [
            'order' => [TerminalOrder::class, 'agent_id'], 'cardOrder' => [BusinessCardOrder::class, 'agent_id'], 'shipment' => [TerminalShipment::class, 'agent_id'], 'settlement' => [AgentSettlement::class, 'agent_id'],
            'fee' => [AgentJoinFee::class, 'agent_id'], 'change' => [AgentChangeRequest::class, 'agent_id'],
        ];
    }

    /** Another account's record of the class (any mode), or null when the demo data has none. */
    private function foreign(string $class, string $column, int $ownId): ?Model
    {
        $q = method_exists($class, 'anyMode') ? $class::anyMode() : $class::query();

        return $q->where($column, '!=', $ownId)->whereNotNull($column)->orderBy('id')->first();
    }

    /**
     * @param  callable(string $route): array<string, array{0: class-string<Model>, 1: string}>  $params
     * @return list<string> the parameter names that were exercised
     */
    private function sweep(string $prefix, string $guard, $user, int $ownId, callable $params, array $skip): array
    {
        $used = [];
        foreach (Route::getRoutes() as $r) {
            $name = (string) $r->getName();
            if (! str_starts_with($name, $prefix) || ! $r->parameterNames() || in_array($name, $skip, true)) {
                continue;
            }
            $map = $params($name);
            $uri = '/'.$r->uri();
            $records = [];
            foreach ($r->parameterNames() as $p) {
                if ($p === 'delivery') {   // a delivery of the foreign endpoint
                    $endpoint = $records['endpoint'] ?? null;
                    $d = $endpoint ? WebhookDelivery::where('webhook_endpoint_id', $endpoint->id)->first() : null;
                    $uri = str_replace('{delivery}', (string) ($d?->id ?? 1), $uri);

                    continue;
                }
                $this->assertArrayHasKey($p, $map, "{$name}: unknown parameter {$p}");
                $rec = $this->foreign($map[$p][0], $map[$p][1], $ownId);
                if (! $rec) {
                    continue 2;
                }
                $records[$p] = $rec;
                $uri = str_replace('{'.$p.'}', (string) $rec->getRouteKey(), $uri);
            }
            foreach (array_diff($r->methods(), ['HEAD']) as $method) {
                $before = array_map(fn (Model $m) => $m->fresh()?->getAttributes(), $records);
                $res = $this->actingAs($user, $guard)->call($method, $uri, ['status' => 'canceled', 'reason' => 'x', 'memo' => 'x']);
                $this->assertContains($res->getStatusCode(), [403, 404], "{$method} {$name} {$uri} answered {$res->getStatusCode()}");
                $after = array_map(fn (Model $m) => $m->fresh()?->getAttributes(), $records);
                $this->assertSame($before, $after, "{$method} {$name} changed another account's record");
            }
            array_push($used, ...array_keys($records));
        }

        return array_values(array_unique($used));
    }

    /** 加盟店ユーザーがURLのIDを他加盟店のもの（決済・返金・リンク・ボタン・請求書・利用料請求書・端末・Webhook・APIキー・変更申請）に書き換えても、閲覧・操作できない */
    public function test_merchants_cannot_reach_other_merchants_records(): void
    {
        $user = MerchantUser::where('email', 'owner@example.com')->sole();
        $used = $this->sweep('merchant.', 'merchant', $user, (int) $user->merchant_id, fn ($route) => $this->merchantParams($route),
            ['merchant.agent-return', 'merchant.login.continue', 'merchant.view-as', 'merchant.cashback.show', 'merchant.apply.documents', 'merchant.apply.resubmit', 'merchant.password.reset',
                'merchant.wallets.edit', 'merchant.wallets.store', 'merchant.wallets.check', 'merchant.wallets.confirm', 'merchant.wallets.show']);
        foreach (['payment', 'refund', 'link', 'button', 'invoice', 'terminal'] as $p) {
            $this->assertContains($p, $used, "the demo data has no other merchant's {$p}");
        }
    }

    /** 代理店ユーザーがURLのIDを他代理店のもの（端末注文・出荷・精算書・加盟金・変更申請）に書き換えても、閲覧・操作できない */
    public function test_agents_cannot_reach_other_agents_records(): void
    {
        $user = AgentUser::where('email', 'owner@example.com')->sole();
        $used = $this->sweep('agent.', 'agent', $user, (int) $user->agent_id, fn () => $this->agentParams(),
            ['agent.sso', 'agent.login.continue', 'agent.apply.documents', 'agent.apply.resubmit', 'agent.password.reset', 'agent.join-fees.signed']);
        foreach (['order', 'cardOrder', 'settlement'] as $p) {
            $this->assertContains($p, $used, "the demo data has no other agent's {$p}");
        }
    }

    /** 他加盟店のCSV・一覧に自社以外の決済が混ざらない（URLのクエリで加盟店を指定しても無視される） */
    public function test_lists_and_csv_ignore_a_merchant_in_the_query(): void
    {
        $user = MerchantUser::where('email', 'owner@example.com')->sole();
        $other = Payment::where('merchant_id', '!=', $user->merchant_id)->orderBy('id')->firstOrFail();
        $otherCode = $other->merchant->code;
        $csv = $this->actingAs($user, 'merchant')->get('/merchant/payments.csv?merchant='.$otherCode.'&merchant_id='.$other->merchant_id)->assertOk()->streamedContent();
        $this->assertStringNotContainsString($other->public_id, $csv);
        $this->actingAs($user, 'merchant')->get('/merchant/payments?merchant='.$otherCode.'&merchant_id='.$other->merchant_id.'&q='.$other->public_id)
            ->assertOk()->assertDontSee('/merchant/payments/'.$other->public_id)->assertSee('該当する取引はありません');   // the id only echoes in the search box
    }
}
