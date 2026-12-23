<?php

namespace Tests\Feature\Portal;

use App\Mail\BusinessCardOrderMail;
use App\Mail\BusinessCardOrderReceivedMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\BusinessCardOrder;
use App\Models\Setting;
use App\Services\BusinessCards\BusinessCardOrders;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class BusinessCardOrderTest extends TestCase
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
        $this->user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => '佐藤 一郎', 'email' => 'sato@example.com', 'password' => 'correct-horse-42']);
    }

    private function input(array $over = []): array
    {
        return array_merge(['quantity' => 4, 'ship' => 'registered', 'card_name_ja' => '山田 太郎', 'card_name_en' => 'Taro Yamada',
            'card_email' => 'taro.yamada@example.com', 'card_company_ja' => '株式会社サンプル商事', 'card_company_en' => 'Sample Trading Co., Ltd.',
            'card_postal' => '1000001', 'card_address_ja' => '東京都千代田区1-2-3 サンプルビル4階', 'card_address_en' => 'Sample Building 4F, 1-2-3, Chiyoda-ku, Tokyo'], $over);
    }

    private function admin(string $role = 'admin'): AdminUser
    {
        return AdminUser::create(['name' => $role, 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    private function order(array $over = []): BusinessCardOrder
    {
        $this->actingAs($this->user, 'agent')->post('/agent/business-cards', $this->input($over))->assertRedirect();

        return BusinessCardOrder::latest('id')->firstOrFail();
    }

    public function test_quote_is_tax_inclusive_with_shipping_per_three_boxes(): void
    {
        $q = fn (int $n) => array_values(array_intersect_key(BusinessCardOrders::quote($n), array_flip(['subtotal', 'shipping', 'total', 'tax'])));
        $this->assertSame([1100, 240, 1340, 121], $q(1));
        $this->assertSame([3300, 240, 3540, 321], $q(3));
        $this->assertSame([4400, 480, 4880, 443], $q(4));
        $this->assertSame([6600, 480, 7080, 643], $q(6));
        $this->assertSame([33000, 2400, 35400, 3218], $q(30));
    }

    public function test_the_form_shows_the_template_prefilled_and_validates(): void
    {
        $this->actingAs($this->user, 'agent')->get('/agent/business-cards/order')->assertOk()
            ->assertSee('名刺のイメージ')->assertSee('img/business-card/ganecci-front.webp', false)->assertSee('img/business-card/ganecci-back.webp', false)
            ->assertSee('data-bc="name_ja"', false)->assertSee('data-bc-input="address_en"', false)->assertSee('js/business-card.js', false)
            ->assertSee('value="佐藤 一郎"', false)->assertSee('value="sato@example.com"', false)->assertSee('value="株式会社リンク"', false)
            ->assertSee('value="150-0001"', false)->assertSee('¥1,340');

        $post = fn (array $over) => $this->actingAs($this->user, 'agent')->post('/agent/business-cards/order/confirm', $this->input($over));
        $post(['card_name_ja' => '', 'card_name_en' => '', 'card_email' => '', 'card_company_ja' => '', 'card_company_en' => '', 'card_postal' => '',
            'card_address_ja' => '', 'card_address_en' => ''])
            ->assertSessionHasErrors(['card_name_ja', 'card_name_en', 'card_email', 'card_company_ja', 'card_company_en', 'card_postal', 'card_address_ja', 'card_address_en']);
        $post(['card_email' => 'not-an-email'])->assertSessionHasErrors('card_email');
        $post(['card_name_en' => '山田'])->assertSessionHasErrors('card_name_en');
        $post(['quantity' => 0])->assertSessionHasErrors('quantity');
        $post(['quantity' => 31])->assertSessionHasErrors('quantity');
        $post(['ship' => 'other'])->assertSessionHasErrors(['ship_name', 'ship_postal', 'ship_address', 'ship_phone']);
        $post(['ship' => 'other', 'ship_name' => 'x', 'ship_postal' => '1000001', 'ship_address' => '123 Main St, Seoul', 'ship_phone' => '03-1111-2222'])
            ->assertSessionHasErrors('ship_address');
        $this->agent->update(['address' => 'Seoul']);
        $this->user->unsetRelation('agent');
        $post([])->assertSessionHasErrors('ship');
        $this->assertSame(0, BusinessCardOrder::count());
    }

    public function test_agent_confirms_and_orders_and_both_mails_go_out(): void
    {
        Mail::fake();
        $this->actingAs($this->user, 'agent')->followingRedirects()->post('/agent/business-cards/order/confirm', $this->input(['quantity' => 30]))->assertOk()
            ->assertSee('こちらで購入で間違い無いですか？')->assertSee('修正する')->assertSee('購入を確定する')
            ->assertSee('Taro Yamada')->assertSee('〒100-0001')->assertSee('¥33,000')->assertSee('¥2,400')->assertSee('¥35,400')->assertSee('¥3,218')
            ->assertSee('東京都渋谷区1-1')->assertSee('2026-12-17')->assertSee('data-bc="name_en"', false);
        // 修正する: back to the form with what was entered
        $this->actingAs($this->user, 'agent')->post('/agent/business-cards/order/back', $this->input(['card_name_en' => 'Jiro Yamada']))
            ->assertRedirect('/agent/business-cards/order')->assertSessionHasInput('card_name_en', 'Jiro Yamada');
        $this->assertSame(0, BusinessCardOrder::count());

        $res = $this->actingAs($this->user, 'agent')->post('/agent/business-cards', $this->input(['ship' => 'other', 'ship_name' => '倉庫',
            'ship_postal' => '1000001', 'ship_address' => '東京都千代田区1-1', 'ship_phone' => '03-1111-2222']));
        $o = BusinessCardOrder::firstOrFail();
        $res->assertRedirect('/agent/business-cards/BC-0001');
        $this->assertSame(['BC-0001', 4, 1100, 4400, 480, 4880, 443, 'unpaid', '2026-12-17'],
            [$o->number, $o->quantity, $o->unit_price_jpy, $o->subtotal_jpy, $o->shipping_jpy, $o->total_jpy, $o->tax_jpy, $o->status, $o->due_on->toDateString()]);
        $this->assertSame(['Taro Yamada', '100-0001', 'taro.yamada@example.com'], [$o->card['name_en'], $o->card['postal'], $o->card['email']]);
        $this->assertSame(['倉庫', '100-0001'], [$o->ship_to['name'], $o->ship_to['postal']]);
        $this->assertNotSame('', $o->payee['bank']);
        $this->assertTrue(AuditLog::where('action', 'business_card_order.placed')->where('subject_id', $o->id)->exists());

        Mail::assertSent(BusinessCardOrderMail::class, function ($m) use ($o) {
            $html = $m->render();

            return $m->hasTo('agent@example.com') && $m->kind === 'placed' && str_contains($html, 'BC-0001') && str_contains($html, 'BC0001')
                && ! str_contains($html, $o->payee['bank']) && ! str_contains($html, '3148196');
        });
        Mail::assertSent(BusinessCardOrderReceivedMail::class, function ($m) {
            $html = $m->render();

            return $m->hasTo('card@minapay-crypto.com') && str_contains($html, 'BC-0001') && str_contains($html, '株式会社リンク')
                && str_contains($html, 'Taro Yamada') && str_contains($html, 'Sample Trading Co., Ltd.') && str_contains($html, '倉庫')
                && str_contains($html, '¥4,880') && str_contains($html, '/admin/business-card-orders/BC-0001') && ! str_contains($html, '3148196');
        });

        $this->actingAs($this->user, 'agent')->get('/agent/business-cards')->assertOk()->assertSee('BC-0001')->assertSee('山田 太郎');
        $this->actingAs($this->user, 'agent')->get('/agent/business-cards/BC-0001')->assertOk()->assertSee('お振込先')->assertSee('3148196')
            ->assertSee('BC0001')->assertSee('注文受付・入金待ち')->assertSee('Sample Building 4F', false);
        $this->assertSame('BC-0002', $this->order()->number);
    }

    public function test_the_operator_address_comes_from_config_and_mail_failures_keep_the_order(): void
    {
        Mail::fake();
        config(['operator.business_card_order_email' => 'cards@example.net']);
        $this->order();
        Mail::assertSent(BusinessCardOrderReceivedMail::class, fn ($m) => $m->hasTo('cards@example.net'));

        Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));
        $this->order();
        $this->assertSame(2, BusinessCardOrder::count());
    }

    public function test_ordering_is_closed_without_the_operator_bank_account(): void
    {
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => array_merge((array) Setting::get('invoice_issuer', []), ['bank' => ''])]);
        $this->actingAs($this->user, 'agent')->get('/agent/business-cards/order')->assertOk()->assertSee('ただいま名刺のご注文を受け付けていません');
        $this->actingAs($this->user, 'agent')->post('/agent/business-cards', $this->input())->assertRedirect('/agent/business-cards/order');
        $this->assertSame(0, BusinessCardOrder::count());
        $this->actingAs($this->admin(), 'admin')->get('/admin/business-card-orders')->assertOk()->assertSee('振込先口座が未設定です');
    }

    public function test_admin_moves_the_order_through_its_statuses(): void
    {
        Mail::fake();
        $o = $this->order();
        $admin = $this->admin();
        $url = "/admin/business-card-orders/{$o->number}";
        $this->actingAs($admin, 'admin')->get('/admin/business-card-orders')->assertOk()->assertSee('BC-0001')->assertSee('株式会社リンク')->assertSee('山田 太郎');
        $this->actingAs($admin, 'admin')->get('/admin/business-card-orders?status=paid')->assertOk()->assertDontSee('BC-0001');
        $this->actingAs($admin, 'admin')->get($url)->assertOk()->assertSee('入金の記録')->assertSee('Sample Trading Co., Ltd.')
            ->assertSee('data-bc="company_en"', false)->assertSee('代理店が注文');

        // nothing but payment comes first
        $this->actingAs($admin, 'admin')->post("{$url}/produce")->assertSessionHas('error');
        $this->actingAs($admin, 'admin')->post("{$url}/ship", ['carrier' => 'ヤマト運輸'])->assertSessionHas('error');

        $this->actingAs($admin, 'admin')->post("{$url}/paid", ['paid_on' => '2026-12-11'])->assertSessionHasErrors('paid_on');   // not in the future
        $this->actingAs($admin, 'admin')->post("{$url}/paid", ['paid_on' => '2026-12-10', 'note' => 'BC0001 リンク'])->assertSessionHas('status');
        $this->assertSame(['paid', '2026-12-10', 'BC0001 リンク'], [$o->fresh()->status, $o->fresh()->paid_on->toDateString(), $o->fresh()->payment_note]);
        Mail::assertSent(BusinessCardOrderMail::class, fn ($m) => $m->kind === 'paid' && $m->hasTo('agent@example.com'));
        $this->actingAs($admin, 'admin')->post("{$url}/paid", ['paid_on' => '2026-12-10'])->assertSessionHas('error');
        $this->actingAs($admin, 'admin')->post("{$url}/ship", ['carrier' => 'ヤマト運輸'])->assertSessionHas('error');

        $this->actingAs($admin, 'admin')->post("{$url}/produce")->assertSessionHas('status');
        $this->assertSame('producing', $o->fresh()->status);
        $this->actingAs($admin, 'admin')->post("{$url}/produce")->assertSessionHas('error');

        $this->actingAs($admin, 'admin')->post("{$url}/ship", ['carrier' => '宇宙便'])->assertSessionHasErrors('carrier');
        $this->actingAs($admin, 'admin')->post("{$url}/ship", ['carrier' => '日本郵便', 'tracking_no' => '1234-5678'])->assertSessionHas('status');
        $o->refresh();
        $this->assertSame(['shipped', '日本郵便', '1234-5678'], [$o->status, $o->carrier, $o->tracking_no]);
        Mail::assertSent(BusinessCardOrderMail::class, fn ($m) => $m->kind === 'shipped' && str_contains($m->render(), '1234-5678'));

        // shipped orders cannot be canceled
        $this->actingAs($admin, 'admin')->post("{$url}/cancel", ['reason' => 'x'])->assertSessionHas('error');
        $this->assertSame(['business_card_order.placed', 'business_card_order.paid', 'business_card_order.producing', 'business_card_order.shipped'],
            AuditLog::where('subject_type', 'BusinessCardOrder')->orderBy('id')->pluck('action')->all());
        $this->actingAs($admin, 'admin')->get($url)->assertOk()->assertSee('入金確認')->assertSee('手配中にする')->assertSee('発送');
        $this->actingAs($this->user, 'agent')->get("/agent/business-cards/{$o->number}")->assertOk()->assertSee('日本郵便');
    }

    public function test_admin_cancels_with_a_reason_and_roles_are_enforced(): void
    {
        Mail::fake();
        $o = $this->order();
        $url = "/admin/business-card-orders/{$o->number}";
        $accounting = $this->admin('accounting');
        $viewer = $this->admin('viewer');
        $this->actingAs($viewer, 'admin')->get('/admin/business-card-orders')->assertOk();
        $this->actingAs($viewer, 'admin')->get($url)->assertOk()->assertDontSee('入金の記録');
        $this->actingAs($viewer, 'admin')->post("{$url}/paid", ['paid_on' => '2026-12-10'])->assertForbidden();
        $this->actingAs($accounting, 'admin')->post("{$url}/produce")->assertForbidden();
        $this->actingAs($accounting, 'admin')->post("{$url}/cancel", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($accounting, 'admin')->post("{$url}/paid", ['paid_on' => '2026-12-10'])->assertSessionHas('status');

        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->post("{$url}/cancel", [])->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'admin')->post("{$url}/cancel", ['reason' => '代理店の依頼'])->assertSessionHas('status');
        $o->refresh();
        $this->assertSame(['canceled', '代理店の依頼'], [$o->status, $o->cancel_reason]);
        $this->assertSame('代理店の依頼', AuditLog::where('action', 'business_card_order.canceled')->value('reason'));
        Mail::assertSent(BusinessCardOrderMail::class, fn ($m) => $m->kind === 'canceled');
        $this->actingAs($admin, 'admin')->post("{$url}/produce")->assertSessionHas('error');
        $this->actingAs($this->user, 'agent')->get("/agent/business-cards/{$o->number}")->assertOk()->assertSee('キャンセル済み')->assertDontSee('3148196');
    }

    public function test_agent_cancels_until_arranged_and_cannot_reach_other_agents_orders(): void
    {
        Mail::fake();
        $o = $this->order();
        $this->actingAs($this->user, 'agent')->post("/agent/business-cards/{$o->number}/cancel")->assertSessionHas('status');
        $this->assertSame('canceled', $o->fresh()->status);
        Mail::assertSent(BusinessCardOrderMail::class, fn ($m) => $m->kind === 'canceled');
        $this->actingAs($this->user, 'agent')->post("/agent/business-cards/{$o->number}/cancel")->assertSessionHas('error');

        // paid: still cancelable; once 手配中, neither the agent nor the operator can cancel
        $admin = $this->admin();
        $o2 = $this->order();
        $this->actingAs($admin, 'admin')->post("/admin/business-card-orders/{$o2->number}/paid", ['paid_on' => '2026-12-10']);
        $this->actingAs($this->user, 'agent')->get("/agent/business-cards/{$o2->number}")->assertSee('注文をキャンセル')->assertSee('返金のご連絡');
        $this->actingAs($this->user, 'agent')->post("/agent/business-cards/{$o2->number}/cancel")->assertSessionHas('status');
        $this->assertSame('canceled', $o2->fresh()->status);
        $o4 = $this->order();
        $this->actingAs($admin, 'admin')->post("/admin/business-card-orders/{$o4->number}/paid", ['paid_on' => '2026-12-10']);
        $this->actingAs($admin, 'admin')->post("/admin/business-card-orders/{$o4->number}/produce")->assertSessionHas('status');
        $this->assertSame('手配中', BusinessCardOrder::STATUS['producing'][0]);
        $this->actingAs($this->user, 'agent')->get("/agent/business-cards/{$o4->number}")->assertDontSee('注文をキャンセル');
        $this->actingAs($this->user, 'agent')->post("/agent/business-cards/{$o4->number}/cancel")->assertSessionHas('error');
        $this->actingAs($admin, 'admin')->post("/admin/business-card-orders/{$o4->number}/cancel", ['reason' => 'x'])->assertSessionHas('error');
        $this->assertSame('producing', $o4->fresh()->status);

        $other = Agent::create(['code' => 'A-002', 'agent_rank_id' => $this->agent->agent_rank_id, 'business_type' => 'corp', 'company' => '他社',
            'representative' => 'x', 'email' => 'b@example.com', 'phone' => '03-0000-0000']);
        $ou = AgentUser::create(['agent_id' => $other->id, 'name' => 'x', 'email' => 'b@example.com', 'password' => 'correct-horse-42']);
        $o3 = $this->order();
        $this->actingAs($ou, 'agent')->get("/agent/business-cards/{$o3->number}")->assertNotFound();
        $this->actingAs($ou, 'agent')->post("/agent/business-cards/{$o3->number}/cancel")->assertNotFound();
        $this->actingAs($ou, 'agent')->get('/agent/business-cards')->assertOk()->assertDontSee($o3->number);
        $this->assertSame('unpaid', $o3->fresh()->status);
    }

    /** Registered address without a prefecture: ship to the card's address, which uses the corrected input. */
    public function test_ship_to_the_card_address_follows_a_corrected_prefecture(): void
    {
        $this->agent->update(['address' => '渋谷区1-1']);   // no prefecture
        $this->user->unsetRelation('agent');
        $this->actingAs($this->user, 'agent')->get('/agent/business-cards/order')->assertOk()
            ->assertSee('名刺に記載の住所に送る')->assertSee('登録住所に都道府県がないため')
            ->assertSee('name="ship" value="card" checked', false);

        $post = fn (array $over) => $this->actingAs($this->user, 'agent')->post('/agent/business-cards/order/confirm', $this->input($over));
        $post(['ship' => 'registered'])->assertSessionHasErrors('ship');
        $post(['ship' => 'card', 'card_address_ja' => '千代田区1-2-3'])->assertSessionHasErrors('card_address_ja');
        // corrected: the prefecture typed into the card goes to the delivery address
        $this->actingAs($this->user, 'agent')->followingRedirects()->post('/agent/business-cards/order/confirm', $this->input(['ship' => 'card', 'card_address_ja' => '東京都千代田区1-2-3']))->assertOk()
            ->assertSee('株式会社サンプル商事 山田 太郎 様')->assertSee('〒100-0001 東京都千代田区1-2-3')->assertSee('TEL 03-2222-3333');
        $order = $this->order(['ship' => 'card', 'card_address_ja' => '東京都千代田区1-2-3']);
        $this->assertSame(['name' => '株式会社サンプル商事 山田 太郎 様', 'postal' => '100-0001', 'address' => '東京都千代田区1-2-3', 'phone' => '03-2222-3333'], $order->ship_to);
    }

    /** 代理店精算: a canceled order keeps its charge and gets a minus line on the cancel day; the month nets to zero. */
    public function test_agent_settlement_shows_the_charge_and_its_cancellation_on_the_same_day(): void
    {
        Mail::fake();
        $o = $this->order(['quantity' => 4]);   // ¥4,880
        $this->actingAs($this->user, 'agent')->post("/agent/business-cards/{$o->number}/cancel")->assertSessionHas('status');
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->get("/admin/agent-rewards/{$this->agent->id}?period=2026-12")->assertOk()
            ->assertSeeInOrder(['運営からのご請求', '2026-12-10', $o->number, '名刺 4個', '¥4,880', '2026-12-10', $o->number, '取消：名刺 4個', '−¥4,880', 'ご請求の差引', '¥0']);
        $this->actingAs($admin, 'admin')->get('/admin/agent-rewards?period=2026-12')->assertOk()
            ->assertSee('請求 ¥4,880／取消 −¥4,880')->assertSee('報酬なし・月額費用の請求');
        $this->actingAs($this->user, 'agent')->get('/agent/rewards?period=2026-12')->assertOk()->assertSee('取消：名刺 4個');
    }
}
