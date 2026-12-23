<?php

namespace Tests\Feature\Portal;

use App\Mail\TerminalOrderMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\ProductPrice;
use App\Models\Setting;
use App\Models\Terminal;
use App\Models\TerminalOrder;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TerminalOrderTest extends TestCase
{
    use RefreshDatabase;

    private Agent $agent;

    private AgentUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->seed(MasterSeeder::class);
        $this->agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::orderBy('sort')->value('id'), 'business_type' => 'corp',
            'company' => '株式会社リンク', 'representative' => '佐藤', 'email' => 'agent@example.com', 'phone' => '03-2222-3333',
            'postal_code' => '150-0001', 'address' => '東京都渋谷区1-1']);
        $this->user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => '佐藤', 'email' => 'agent@example.com', 'password' => 'correct-horse-42']);
    }

    private function ready(): void
    {
        ProductPrice::updateOrCreate(['item' => 'shipping', 'effective_from' => '2026-12-01'], ['amount_excl_tax' => 1001, 'tax_rate' => '0.1000']);
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => array_merge((array) Setting::get('invoice_issuer', []),
            ['registration_number' => 'T1234567890123', 'bank' => 'サンプル銀行 本店 普通 1234567'])]);
    }

    private function admin(string $role = 'admin'): AdminUser
    {
        return AdminUser::create(['name' => $role, 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    private function order(int $qty = 3): TerminalOrder
    {
        $this->actingAs($this->user, 'agent')->post('/agent/orders', ['quantity' => $qty, 'ship' => 'registered']);

        return TerminalOrder::latest('id')->firstOrFail();
    }

    public function test_ordering_is_closed_until_prices_and_issuer_are_set(): void
    {
        $this->actingAs($this->user, 'agent')->get('/agent/shop')->assertOk()->assertSee('ただいま端末のご注文を受け付けていません');
        $this->actingAs($this->user, 'agent')->post('/agent/orders', ['quantity' => 1, 'ship' => 'registered'])->assertRedirect('/agent/shop');
        $this->assertSame(0, TerminalOrder::count());
        $this->actingAs($this->admin(), 'admin')->get('/admin/terminal-orders')->assertOk()
            ->assertSee('登録番号（適格請求書）')->assertDontSee('振込先口座');   // the receiving account is seeded
    }

    public function test_agent_places_an_order_and_gets_the_invoice(): void
    {
        Mail::fake();
        $this->ready();
        $this->actingAs($this->user, 'agent')->get('/agent/shop')->assertOk()->assertSee('¥66,000')->assertSee('¥1,101');   // body and per-delivery shipping, tax-inclusive
        $this->actingAs($this->user, 'agent')->post('/agent/shop/confirm', ['quantity' => 0, 'ship' => 'registered'])->assertSessionHasErrors('quantity');
        $this->actingAs($this->user, 'agent')->post('/agent/shop/confirm', ['quantity' => 2, 'ship' => 'other'])
            ->assertSessionHasErrors(['ship_name', 'ship_postal', 'ship_address', 'ship_phone']);
        // shipping once per delivery: 180,000 + 1,001 = 181,001; tax 18,100
        $this->actingAs($this->user, 'agent')->followingRedirects()->post('/agent/shop/confirm', ['quantity' => 3, 'ship' => 'registered'])->assertOk()
            ->assertSee('送料（東京都）')->assertSee('¥199,101')->assertSee('2026-12-17');
        // domestic only
        $this->actingAs($this->user, 'agent')->post('/agent/shop/confirm', ['quantity' => 1, 'ship' => 'other', 'ship_name' => 'x', 'ship_postal' => '1000001',
            'ship_address' => '123 Main St, Seoul', 'ship_phone' => '03-1111-2222'])->assertSessionHasErrors('ship_address');
        // a prefecture's own rate (Okinawa ¥5,000) applies to orders delivered there
        $this->actingAs($this->admin(), 'admin')->put('/admin/masters/shipping-prefectures', ['ship' => [46 => '5000']])->assertSessionHas('status');
        $this->actingAs($this->user, 'agent')->followingRedirects()->post('/agent/shop/confirm', ['quantity' => 1, 'ship' => 'other', 'ship_name' => 'x', 'ship_postal' => '9000001',
            'ship_address' => '沖縄県那覇市1-1', 'ship_phone' => '03-1111-2222'])->assertOk()->assertSee('送料（沖縄県）')->assertSee('¥71,500');   // (60,000 + 5,000) × 1.1
        $this->assertSame(0, TerminalOrder::count());

        $res = $this->actingAs($this->user, 'agent')->post('/agent/orders', ['quantity' => 3, 'ship' => 'other', 'ship_name' => '倉庫',
            'ship_postal' => '1000001', 'ship_address' => '東京都千代田区1-1', 'ship_phone' => '03-1111-2222']);
        $o = TerminalOrder::firstOrFail();
        $res->assertRedirect('/agent/orders/O-0001');
        // per-rate tax on the total: 181,001 × 10% = 18,100 (truncated)
        $this->assertSame([3, 181001, 18100, 199101, 'unpaid', '2026-12-17'], [$o->quantity, $o->subtotal_jpy, $o->tax_jpy, $o->total_jpy, $o->status, $o->due_on->toDateString()]);
        $this->assertSame(['倉庫', '100-0001'], [$o->ship_to['name'], $o->ship_to['postal']]);
        $this->assertSame('T1234567890123', $o->issuer['registration_number']);
        Mail::assertSent(TerminalOrderMail::class, function ($m) {
            $html = $m->render();

            return $m->hasTo('agent@example.com') && $m->kind === 'placed' && str_contains($html, 'OI-0001') && ! str_contains($html, '1234567');
        });

        $this->actingAs($this->user, 'agent')->get('/agent/orders')->assertOk()->assertSee('O-0001');
        $this->actingAs($this->user, 'agent')->get('/agent/orders/O-0001')->assertOk()->assertSee('OI-0001')->assertSee('サンプル銀行')->assertSee('O0001');

        // a later price change does not alter the issued invoice
        ProductPrice::where('item', 'agent_wholesale')->update(['amount_excl_tax' => 99999]);
        $this->assertSame(199101, $o->fresh()->total_jpy);

        // another agent cannot see it
        $other = Agent::create(['code' => 'A-002', 'agent_rank_id' => $this->agent->agent_rank_id, 'business_type' => 'corp', 'company' => '他社',
            'representative' => 'x', 'email' => 'b@example.com', 'phone' => '03-0000-0000']);
        $ou = AgentUser::create(['agent_id' => $other->id, 'name' => 'x', 'email' => 'b@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($ou, 'agent')->get('/agent/orders/O-0001')->assertNotFound();
        $this->actingAs($ou, 'agent')->post('/agent/orders/O-0001/cancel')->assertNotFound();
    }

    public function test_agent_can_cancel_only_before_payment(): void
    {
        Mail::fake();
        $this->ready();
        $o = $this->order();
        $this->actingAs($this->user, 'agent')->post('/agent/orders/O-0001/cancel')->assertSessionHas('status');
        $this->assertSame('canceled', $o->fresh()->status);
        Mail::assertSent(TerminalOrderMail::class, fn ($m) => $m->kind === 'canceled');

        $o2 = $this->order();
        $this->actingAs($this->admin(), 'admin')->post("/admin/terminal-orders/{$o2->number}/paid", ['paid_on' => '2026-12-10']);
        $this->actingAs($this->user, 'agent')->post("/agent/orders/{$o2->number}/cancel")->assertSessionHas('error');
    }

    public function test_admin_runs_the_order_through_to_delivery(): void
    {
        Mail::fake();
        $this->ready();
        $o = $this->order(2);
        $admin = $this->admin();
        $url = "/admin/terminal-orders/{$o->number}";
        $this->actingAs($admin, 'admin')->get('/admin/terminal-orders')->assertOk()->assertSee('O-0001')->assertSee('株式会社リンク');
        $this->actingAs($admin, 'admin')->get($url)->assertOk()->assertSee('入金の記録');

        // serials cannot be assigned before payment
        $this->actingAs($admin, 'admin')->post("$url/assign", ['serials' => "Z1\nZ2"])->assertSessionHas('error');

        $this->actingAs($admin, 'admin')->post("$url/paid", ['paid_on' => '2026-12-11'])->assertSessionHasErrors('paid_on');   // future date
        $this->actingAs($admin, 'admin')->post("$url/paid", ['paid_on' => '2026-12-10', 'note' => 'O0001 カ）リンク'])->assertSessionHas('status');
        $this->assertSame('paid', $o->fresh()->status);
        Mail::assertSent(TerminalOrderMail::class, fn ($m) => $m->kind === 'paid');

        Terminal::create(['serial' => 'USED-1', 'device_no' => 'T-00001', 'status' => 'active']);
        $this->actingAs($admin, 'admin')->post("$url/assign", ['serials' => 'Z108-A'])->assertSessionHasErrors('serial_list');
        $this->actingAs($admin, 'admin')->post("$url/assign", ['serials' => "Z108-A\nZ108-A"])->assertSessionHasErrors('serial_list.1');
        $this->actingAs($admin, 'admin')->post("$url/assign", ['serials' => "Z108-A\nUSED-1"])->assertSessionHasErrors('serial_list.1');
        $this->actingAs($admin, 'admin')->post("$url/assign", ['serials' => "Z108-A\r\nZ108-B\n"])->assertSessionHas('status');
        $this->assertSame('preparing', $o->fresh()->status);
        $this->assertSame(['T-00002', 'T-00003'], $o->terminals()->orderBy('device_no')->pluck('device_no')->all());
        // re-assigning replaces the list
        $this->actingAs($admin, 'admin')->post("$url/assign", ['serials' => "Z108-A\nZ108-C"])->assertSessionHas('status');
        $this->assertSame(['Z108-A', 'Z108-C'], $o->terminals()->orderBy('serial')->pluck('serial')->all());
        $this->assertTrue($o->terminals()->get()->every(fn ($t) => $t->owner_agent_id === $this->agent->id && $t->status === 'stock'));

        // not in the agent's stock until delivered
        $this->actingAs($this->user, 'agent')->get('/agent/stock')->assertOk()->assertDontSee('Z108-A');

        $this->actingAs($admin, 'admin')->post("$url/ship", ['carrier' => '宅配便X'])->assertSessionHasErrors('carrier');
        $this->actingAs($admin, 'admin')->post("$url/ship", ['carrier' => 'ヤマト運輸', 'tracking_no' => '1234-5678-9012'])->assertSessionHas('status');
        $this->assertSame(['shipped', 'ヤマト運輸'], [$o->fresh()->status, $o->fresh()->carrier]);
        Mail::assertSent(TerminalOrderMail::class, fn ($m) => $m->kind === 'shipped' && str_contains($m->render(), '1234-5678-9012'));
        $this->actingAs($admin, 'admin')->post("$url/cancel", ['reason' => 'x'])->assertSessionHas('error');

        $this->actingAs($this->user, 'agent')->post("/agent/orders/{$o->number}/delivered")->assertSessionHas('status');
        $this->assertSame('delivered', $o->fresh()->status);
        $this->actingAs($this->user, 'agent')->get('/agent/stock')->assertOk()->assertSee('Z108-A')->assertSee('Z108-C');
        $this->actingAs($admin, 'admin')->get($url)->assertOk()->assertSee('到着確認');
        $this->actingAs($admin, 'admin')->get("/admin/agents/{$this->agent->id}")->assertOk()->assertSee('O-0001');
    }

    public function test_admin_cancellation_removes_the_assigned_terminals_and_roles_are_enforced(): void
    {
        Mail::fake();
        $this->ready();
        $o = $this->order(1);
        $url = "/admin/terminal-orders/{$o->number}";
        $support = $this->admin('support');
        $this->actingAs($support, 'admin')->get($url)->assertOk()->assertDontSee('入金の記録');
        $this->actingAs($support, 'admin')->post("$url/paid", ['paid_on' => '2026-12-10'])->assertForbidden();
        $accounting = $this->admin('accounting');
        $this->actingAs($accounting, 'admin')->post("$url/paid", ['paid_on' => '2026-12-10'])->assertSessionHas('status');
        $this->actingAs($accounting, 'admin')->post("$url/assign", ['serials' => 'Z1'])->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->post("$url/assign", ['serials' => 'Z1']);
        $this->assertSame(1, Terminal::count());
        $this->actingAs($admin, 'admin')->post("$url/cancel")->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'admin')->post("$url/cancel", ['reason' => '在庫切れ'])->assertSessionHas('status');
        $this->assertSame(['canceled', '在庫切れ'], [$o->fresh()->status, $o->fresh()->cancel_reason]);
        $this->assertSame(0, Terminal::count());
    }
}
