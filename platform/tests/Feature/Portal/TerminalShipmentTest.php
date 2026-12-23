<?php

namespace Tests\Feature\Portal;

use App\Mail\TerminalShipmentMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\Terminal;
use App\Models\TerminalOrder;
use App\Models\TerminalShipment;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TerminalShipmentTest extends TestCase
{
    use RefreshDatabase;

    private Agent $agent;

    private AgentUser $user;

    private Merchant $merchant;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->seed(MasterSeeder::class);
        Mail::fake();
        $this->agent = $this->makeAgent('A-001', 'agent@example.com');
        $this->user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => '佐藤', 'email' => 'agent@example.com', 'password' => 'correct-horse-42']);
        $this->merchant = Merchant::create(['code' => 'M-0001', 'agent_id' => $this->agent->id, 'business_type' => 'corp', 'company' => '株式会社朝凪',
            'store_name' => 'カフェ朝凪', 'industry' => 'food', 'usage' => 'terminal', 'representative' => '山田', 'email' => 'shop@example.com',
            'phone' => '03-0000-0000', 'postal_code' => '100-0001', 'address' => '東京都千代田区1-1', 'enabled_currencies' => ['BTC']]);
        $this->admin = AdminUser::create(['name' => '佐藤', 'email' => 'admin@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
    }

    private function makeAgent(string $code, string $email): Agent
    {
        return Agent::create(['code' => $code, 'agent_rank_id' => AgentRank::orderBy('sort')->value('id'), 'business_type' => 'corp',
            'company' => "代理店{$code}", 'representative' => 'x', 'email' => $email, 'phone' => '03-0000-0000']);
    }

    /** Terminals delivered to the agent through an order. */
    private function stock(Agent $agent, array $serials, string $orderStatus = 'delivered'): void
    {
        $o = TerminalOrder::create(['number' => TerminalOrder::nextNumber(), 'agent_id' => $agent->id, 'quantity' => count($serials), 'lines' => [], 'taxes' => [],
            'subtotal_jpy' => 0, 'tax_jpy' => 0, 'total_jpy' => 0, 'ship_to' => [], 'issuer' => [], 'issued_on' => today(), 'due_on' => today(), 'status' => $orderStatus]);
        foreach ($serials as $s) {
            Terminal::create(['serial' => $s, 'device_no' => Terminal::nextDeviceNo(), 'owner_agent_id' => $agent->id, 'terminal_order_id' => $o->id]);
        }
    }

    private function instruct(int $qty = 1): TerminalShipment
    {
        $this->actingAs($this->admin, 'admin')->post('/admin/shipping', ['merchant_code' => 'm-0001', 'quantity' => $qty, 'due_on' => '2026-12-17'])
            ->assertSessionHas('status');

        return TerminalShipment::latest('id')->firstOrFail();
    }

    public function test_instruction_is_mailed_to_the_referring_agent_and_shown_in_the_portal(): void
    {
        $s = $this->instruct(2);
        $this->assertSame(['S-0001', $this->agent->id, 2, 'requested', 'カフェ朝凪'], [$s->number, $s->agent_id, $s->quantity, $s->status, $s->ship_to['name']]);
        $this->assertNotNull($s->notified_at);
        Mail::assertSent(TerminalShipmentMail::class, fn ($m) => $m->kind === 'request' && $m->hasTo('agent@example.com') && str_contains($m->render(), 'カフェ朝凪'));

        $this->actingAs($this->user, 'agent')->get('/agent')->assertOk()->assertSee('出荷指示があります');
        $this->actingAs($this->user, 'agent')->get('/agent/stock')->assertOk()->assertSee('カフェ朝凪')->assertSee('出荷できる在庫が足りません');
        $this->actingAs($this->user, 'agent')->get('/agent/shipments/S-0001')->assertOk()->assertSee('在庫 0台');

        $other = $this->makeAgent('A-002', 'b@example.com');
        $ou = AgentUser::create(['agent_id' => $other->id, 'name' => 'x', 'email' => 'b@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($ou, 'agent')->get('/agent/shipments/S-0001')->assertNotFound();
        $this->actingAs($ou, 'agent')->post('/agent/shipments/S-0001/ship', [])->assertNotFound();

        $this->actingAs($this->admin, 'admin')->get('/admin/shipping')->assertOk()->assertSee('S-0001')->assertSee('A-001');
        $this->actingAs($this->admin, 'admin')->get("/admin/merchants/{$this->merchant->id}")->assertOk()->assertSee('S-0001');
        $this->travelTo(Carbon::parse('2026-12-18 09:00:00'));
        $this->actingAs($this->admin, 'admin')->get('/admin/shipping?status=overdue')->assertOk()->assertSee('S-0001')->assertSee('期限超過');
    }

    public function test_agent_registers_the_shipment_from_delivered_stock_and_the_merchant_is_notified(): void
    {
        $this->stock($this->agent, ['Z-1', 'Z-2', 'Z-3']);
        $this->stock($this->agent, ['Z-9'], 'shipped');          // not yet arrived: not in stock
        $other = $this->makeAgent('A-002', 'b@example.com');
        $this->stock($other, ['Y-1']);
        $s = $this->instruct(2);
        $ids = Terminal::pluck('id', 'serial');

        $this->actingAs($this->user, 'agent')->get('/agent/shipments/S-0001')->assertOk()->assertSee('Z-1')->assertSee('Z-3')->assertDontSee('Z-9')->assertDontSee('Y-1');

        $post = fn (array $over) => $this->actingAs($this->user, 'agent')->post('/agent/shipments/S-0001/ship',
            $over + ['shipped_on' => '2026-12-10', 'carrier' => 'ヤマト運輸', 'tracking_no' => '1111-2222']);
        $post(['terminal_ids' => [$ids['Z-1']]])->assertSessionHasErrors('terminal_ids');
        $post(['terminal_ids' => [$ids['Z-1'], $ids['Y-1']]])->assertSessionHasErrors('terminal_ids');       // another agent's terminal
        $post(['terminal_ids' => [$ids['Z-1'], $ids['Z-9']]])->assertSessionHasErrors('terminal_ids');       // not arrived
        $post(['terminal_ids' => [$ids['Z-1'], $ids['Z-2']], 'shipped_on' => '2026-12-11'])->assertSessionHasErrors('shipped_on');
        $this->assertSame('requested', $s->fresh()->status);

        $post(['terminal_ids' => [$ids['Z-1'], $ids['Z-3']]])->assertRedirect('/agent/stock');
        $s->refresh();
        $this->assertSame(['shipped', 'ヤマト運輸', '1111-2222', 'agent'], [$s->status, $s->carrier, $s->tracking_no, $s->shipped_by_type]);
        foreach (['Z-1', 'Z-3'] as $serial) {
            $t = Terminal::where('serial', $serial)->first();
            $this->assertSame([$this->merchant->id, $s->id, 'shipped', $this->agent->id], [$t->merchant_id, $t->terminal_shipment_id, $t->status, $t->owner_agent_id]);
        }
        $this->assertNull(Terminal::where('serial', 'Z-2')->value('merchant_id'));
        Mail::assertSent(TerminalShipmentMail::class, fn ($m) => $m->kind === 'shipped' && $m->hasTo('shop@example.com') && str_contains($m->render(), '1111-2222'));
        $post(['terminal_ids' => [$ids['Z-2']]])->assertRedirect()->assertSessionHas('error', '状態が変わったため操作できませんでした。画面を更新してください。');

        // the merchant sees the incoming terminals; the agent sees them as shipped
        $owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($owner, 'merchant')->get('/merchant/terminals')->assertOk()->assertSee('出荷済');
        $this->actingAs($this->user, 'agent')->get('/agent/stock')->assertOk()->assertSee('カフェ朝凪')->assertSee('発送済');
        $this->actingAs($this->admin, 'admin')->get('/admin/shipping/S-0001')->assertOk()->assertSee('1111-2222')->assertSee('出荷登録');
    }

    public function test_operator_ships_to_merchants_without_an_agent_and_admin_can_cancel(): void
    {
        $this->merchant->update(['agent_id' => null]);
        $this->actingAs($this->admin, 'admin')->post('/admin/terminals', ['serials' => "OP-1\nOP-2\nOP-1"])->assertSessionHasErrors('serial_list.2');
        $this->actingAs($this->admin, 'admin')->post('/admin/terminals', ['serials' => "OP-1\nOP-2"])->assertSessionHas('status');
        $this->assertSame(2, Terminal::query()->inStock(null)->count());
        $s = $this->instruct(1);
        $this->assertNull($s->agent_id);
        Mail::assertNotSent(TerminalShipmentMail::class, fn ($m) => $m->kind === 'request');

        $op1 = Terminal::where('serial', 'OP-1')->value('id');
        $this->actingAs($this->admin, 'admin')->get('/admin/shipping/S-0001')->assertOk()->assertSee('OP-2');
        $this->actingAs($this->admin, 'admin')->post('/admin/shipping/S-0001/ship', ['terminal_ids' => [$op1], 'shipped_on' => '2026-12-10', 'carrier' => '日本郵便'])
            ->assertSessionHas('status');
        $this->assertSame([$this->merchant->id, 'shipped'], [Terminal::find($op1)->merchant_id, Terminal::find($op1)->status]);
        $this->assertSame('admin', $s->fresh()->shipped_by_type);

        // cancel: reason required, only while waiting; the agent is told
        $this->merchant->update(['agent_id' => $this->agent->id]);
        $s2 = $this->instruct(1);
        $this->actingAs($this->admin, 'admin')->post("/admin/shipping/{$s2->number}/cancel")->assertSessionHasErrors('reason');
        $this->actingAs($this->admin, 'admin')->post("/admin/shipping/{$s2->number}/cancel", ['reason' => '加盟店都合'])->assertSessionHas('status');
        $this->assertSame('canceled', $s2->fresh()->status);
        Mail::assertSent(TerminalShipmentMail::class, fn ($m) => $m->kind === 'canceled' && $m->hasTo('agent@example.com'));
        $this->actingAs($this->admin, 'admin')->post('/admin/shipping/S-0001/cancel', ['reason' => 'x'])->assertRedirect()->assertSessionHas('error', '状態が変わったため操作できませんでした。画面を更新してください。');
    }

    public function test_terminal_management_roles_and_owner_change(): void
    {
        $this->stock($this->agent, ['Z-1']);
        $t = Terminal::firstOrFail();
        $support = AdminUser::create(['name' => 's', 'email' => 's@example.com', 'password' => 'correct-horse-42', 'role' => 'support']);
        $this->actingAs($support, 'admin')->get('/admin/terminals')->assertOk()->assertSee('Z-1')->assertDontSee('運営の在庫として登録');
        $this->actingAs($support, 'admin')->get("/admin/terminals/{$t->id}")->assertOk()->assertSee('A-001');
        $this->actingAs($support, 'admin')->post('/admin/terminals', ['serials' => 'X'])->assertForbidden();
        $this->actingAs($support, 'admin')->get('/admin/shipping/create')->assertForbidden();

        $this->actingAs($this->admin, 'admin')->get('/admin/terminals?owner=A-001')->assertOk()->assertSee('Z-1');
        $this->actingAs($this->admin, 'admin')->get('/admin/terminals?owner=operator')->assertOk()->assertDontSee('Z-1');
        $other = $this->makeAgent('A-002', 'b@example.com');
        $this->actingAs($this->admin, 'admin')->put("/admin/terminals/{$t->id}", ['owner_agent_id' => $other->id, 'memo' => '移管'])->assertSessionHas('status');
        $this->assertSame([$other->id, '移管'], [$t->fresh()->owner_agent_id, $t->fresh()->memo]);
        $this->actingAs($this->admin, 'admin')->get("/admin/terminals/{$t->id}")->assertOk()->assertSee('情報を変更');
    }
}
