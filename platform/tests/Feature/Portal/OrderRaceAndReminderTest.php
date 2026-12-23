<?php

namespace Tests\Feature\Portal;

use App\Mail\BusinessCardOrderMail;
use App\Mail\TerminalOrderMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\BusinessCardOrder;
use App\Models\Terminal;
use App\Models\TerminalOrder;
use App\Services\Billing\FeeBilling;
use App\Services\Billing\OrderDunning;
use App\Services\BusinessCards\BusinessCardOrders;
use App\Services\Terminals\TerminalOrders;
use Database\Seeders\MasterSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Order changes re-check the status under a row lock, numbers never collide, and unpaid orders get payment reminders. */
class OrderRaceAndReminderTest extends TestCase
{
    use RefreshDatabase;

    private const STALE = '状態が変わったため操作できませんでした。画面を更新してください。';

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
        $this->user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => '佐藤', 'email' => 'sato@example.com', 'password' => 'correct-horse-42']);
    }

    private function admin(string $role = 'admin'): AdminUser
    {
        return AdminUser::create(['name' => $role, 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    private function terminalOrder(array $over = []): TerminalOrder
    {
        return DB::transaction(fn () => TerminalOrder::create($over + ['number' => TerminalOrder::nextNumber(), 'agent_id' => $this->agent->id, 'quantity' => 2,
            'lines' => [], 'taxes' => [], 'subtotal_jpy' => 120000, 'tax_jpy' => 12000, 'total_jpy' => 132000,
            'ship_to' => ['name' => 'x', 'postal' => '1', 'address' => 'x', 'phone' => '0'], 'issuer' => app(FeeBilling::class)->issuer(),
            'issued_on' => today(), 'due_on' => today()->addDays(7)]));
    }

    private function card(array $over = []): BusinessCardOrder
    {
        return DB::transaction(fn () => BusinessCardOrder::create($over + ['number' => BusinessCardOrder::nextNumber(), 'agent_id' => $this->agent->id, 'quantity' => 1,
            'unit_price_jpy' => 1100, 'subtotal_jpy' => 1100, 'shipping_jpy' => 240, 'total_jpy' => 1340, 'tax_jpy' => 121, 'card' => ['name_ja' => '山田'],
            'ship_to' => ['name' => 'x', 'postal' => '1', 'address' => 'x', 'phone' => '0'], 'payee' => ['company' => 'x', 'postal' => '', 'address' => '',
                'registration_number' => '', 'bank' => 'x'], 'due_on' => today()->addDays(7)]));
    }

    public function test_terminal_order_actions_on_a_changed_order_return_with_a_message(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $o = $this->terminalOrder(['status' => 'paid', 'paid_on' => '2026-12-10']);
        $url = "/admin/terminal-orders/{$o->number}";

        // the agent cannot cancel once paid
        $this->actingAs($this->user, 'agent')->post("/agent/orders/{$o->number}/cancel")
            ->assertSessionHas('error', 'ご入金の確認後はキャンセルできません。運営までお問い合わせください。');
        $this->assertSame('paid', $o->fresh()->status);

        // the order was canceled in another tab: nothing else goes through
        $this->actingAs($admin, 'admin')->post("$url/cancel", ['reason' => '在庫切れ'])->assertSessionHas('status');
        $this->actingAs($admin, 'admin')->post("$url/assign", ['serials' => "Z1\nZ2"])->assertSessionHas('error', self::STALE);
        $this->assertSame(0, Terminal::count());
        $this->actingAs($admin, 'admin')->post("$url/ship", ['carrier' => 'ヤマト運輸'])->assertSessionHas('error', self::STALE);
        $this->actingAs($admin, 'admin')->post("$url/delivered")->assertSessionHas('error', self::STALE);
        $this->actingAs($admin, 'admin')->post("$url/paid", ['paid_on' => '2026-12-10'])->assertSessionHas('error', self::STALE);
        $this->actingAs($admin, 'admin')->post("$url/cancel", ['reason' => 'x'])->assertSessionHas('error', self::STALE);
        $this->actingAs($this->user, 'agent')->post("/agent/orders/{$o->number}/cancel")->assertSessionHas('error', 'このご注文はすでにキャンセルされています。');
        $this->assertSame(1, AuditLog::where('action', 'terminal_order.canceled')->count());
        $this->actingAs($admin, 'admin')->get($url)->assertOk()->assertSee('要返金');

        // the service checks the locked row, not the copy it was given
        $o2 = $this->terminalOrder(['status' => 'preparing', 'paid_on' => '2026-12-10']);
        $stale = TerminalOrder::find($o2->id);
        TerminalOrder::whereKey($o2->id)->update(['status' => 'canceled']);
        $this->assertFalse(app(TerminalOrders::class)->ship($stale, 'ヤマト運輸', null, $admin));
        $this->assertFalse(app(TerminalOrders::class)->cancel($stale, TerminalOrders::ADMIN_CANCELABLE, 'x', 'x', $admin));
        $this->assertSame('canceled', $o2->fresh()->status);
        $this->assertNull($o2->fresh()->refund_status);
    }

    public function test_business_card_cancel_explains_why_it_is_refused(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $o = $this->card(['status' => 'producing', 'paid_on' => '2026-12-10']);
        $this->actingAs($this->user, 'agent')->post("/agent/business-cards/{$o->number}/cancel")->assertRedirect()->assertSessionHas('error', '手配中のためキャンセルできません。');
        $this->actingAs($admin, 'admin')->post("/admin/business-card-orders/{$o->number}/cancel", ['reason' => 'x'])->assertSessionHas('error', '手配中のためキャンセルできません。');
        $o->update(['status' => 'shipped']);
        $this->actingAs($this->user, 'agent')->post("/agent/business-cards/{$o->number}/cancel")->assertSessionHas('error', '発送済みのためキャンセルできません。');
        $o->update(['status' => 'canceled']);
        $this->actingAs($this->user, 'agent')->post("/agent/business-cards/{$o->number}/cancel")->assertSessionHas('error', 'このご注文はすでにキャンセルされています。');
        $this->actingAs($this->user, 'agent')->from("/agent/business-cards/{$o->number}")->post("/agent/business-cards/{$o->number}/cancel")
            ->assertRedirect("/agent/business-cards/{$o->number}");
        $this->actingAs($this->user, 'agent')->followingRedirects()->from("/agent/business-cards/{$o->number}")
            ->post("/agent/business-cards/{$o->number}/cancel")->assertOk()->assertSee('このご注文はすでにキャンセルされています。');

        $stale = BusinessCardOrder::find($this->card(['status' => 'paid', 'paid_on' => '2026-12-10'])->id);
        BusinessCardOrder::whereKey($stale->id)->update(['status' => 'producing']);
        $this->assertFalse(app(BusinessCardOrders::class)->cancel($stale, 'x', $admin));
        $this->assertSame('producing', $stale->fresh()->status);
    }

    public function test_numbers_come_from_a_counter_and_never_repeat(): void
    {
        // Two orders numbered in the same transaction (as two agents at the same moment would be, each having
        // locked only its own row before): the counter hands out different numbers.
        DB::transaction(function () {
            $this->assertSame(['O-0001', 'O-0002'], [TerminalOrder::nextNumber(), TerminalOrder::nextNumber()]);
            $this->assertSame(['BC-0001', 'BC-0002'], [BusinessCardOrder::nextNumber(), BusinessCardOrder::nextNumber()]);
        });
        $this->assertSame(2, (int) DB::table('number_sequences')->where('name', 'terminal_orders')->value('value'));
        // a number taken another way (e.g. demo data) is skipped over
        $this->terminalOrder(['number' => 'O-0007']);
        $this->assertSame('O-0008', $this->terminalOrder()->number);
        // a removed latest order does not hand its number out again
        TerminalOrder::where('number', 'O-0008')->delete();
        $this->assertSame('O-0009', $this->terminalOrder()->number);
        $this->assertSame('BC-0003', $this->card()->number);

        // the order forms use it too, for every agent
        Mail::fake();
        $other = Agent::create(['code' => 'A-002', 'agent_rank_id' => $this->agent->agent_rank_id, 'business_type' => 'corp', 'company' => '他社',
            'representative' => 'x', 'email' => 'b@example.com', 'phone' => '03-0000-0000', 'postal_code' => '150-0001', 'address' => '東京都渋谷区2-2']);
        $u2 = AgentUser::create(['agent_id' => $other->id, 'name' => 'x', 'email' => 'b2@example.com', 'password' => 'correct-horse-42']);
        $input = ['quantity' => 1, 'ship' => 'registered', 'card_name_ja' => '山田', 'card_name_en' => 'Yamada', 'card_email' => 'y@example.com',
            'card_company_ja' => '会社', 'card_company_en' => 'Co', 'card_postal' => '1000001', 'card_address_ja' => '東京都千代田区1', 'card_address_en' => 'Tokyo'];
        $this->actingAs($this->user, 'agent')->post('/agent/business-cards', $input)->assertRedirect('/agent/business-cards/BC-0004');
        $this->actingAs($u2, 'agent')->post('/agent/business-cards', $input)->assertRedirect('/agent/business-cards/BC-0005');
    }

    public function test_unpaid_orders_get_reminders_once_per_step_and_stay_open(): void
    {
        Mail::fake();
        $order = $this->terminalOrder();   // due 2026-12-17
        $card = $this->card();             // due 2026-12-17
        $paid = $this->card(['status' => 'paid', 'paid_on' => '2026-12-10']);
        $run = fn () => app(OrderDunning::class)->run();

        $this->travelTo(Carbon::parse('2026-12-14 10:00:00'));
        $this->assertSame(0, $run());
        $this->travelTo(Carbon::parse('2026-12-15 10:00:00'));
        $this->assertSame(2, $run());
        $this->assertSame(0, $run());   // once per step
        Mail::assertSent(TerminalOrderMail::class, fn ($m) => $m->kind === 'due_soon' && $m->hasTo('agent@example.com')
            && str_contains($m->envelope()->subject, 'お支払い期限が近づいています') && str_contains($m->render(), '2026-12-17') && str_contains($m->render(), 'O0001'));
        Mail::assertSent(BusinessCardOrderMail::class, fn ($m) => $m->kind === 'due_soon' && str_contains($m->render(), 'BC0001'));

        $this->travelTo(Carbon::parse('2026-12-18 10:00:00'));
        $this->assertSame(2, $run());
        $this->travelTo(Carbon::parse('2026-12-24 10:00:00'));
        $this->assertSame(2, $run());
        $this->travelTo(Carbon::parse('2026-12-31 10:00:00'));
        $this->assertSame(0, $run());
        Mail::assertSent(BusinessCardOrderMail::class, fn ($m) => $m->kind === 'final' && str_contains($m->envelope()->subject, '再度のお願い'));
        $this->assertSame(['due_soon', 'overdue', 'final'], array_keys($order->fresh()->reminders));
        // never canceled automatically
        $this->assertSame(['unpaid', 'unpaid'], [$order->fresh()->status, $card->fresh()->status]);
        Mail::assertNotSent(BusinessCardOrderMail::class, fn ($m) => $m->order->is($paid) && in_array($m->kind, ['due_soon', 'overdue', 'final'], true));
        $this->assertSame(3, AuditLog::where('action', 'terminal_order.reminded')->count());
        $this->actingAs($this->admin(), 'admin')->get("/admin/terminal-orders/{$order->number}")->assertOk()->assertSee('自動：お支払いのお知らせメール');

        // an order found late gets only its latest step
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00'));
        $late = $this->card();   // due 2026-12-08
        $this->travelTo(Carbon::parse('2026-12-31 10:00:00'));
        $this->assertSame(1, $run());
        $this->assertSame(['due_soon' => 'skipped', 'overdue' => 'skipped'], array_intersect_key($late->fresh()->reminders, ['due_soon' => 1, 'overdue' => 1]));

        $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->description);
        $this->assertContains('order-reminders', $events->all());
    }
}
