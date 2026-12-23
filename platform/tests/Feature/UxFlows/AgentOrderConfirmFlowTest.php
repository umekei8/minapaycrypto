<?php

namespace Tests\Feature\UxFlows;

use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\BusinessCardOrder;
use App\Models\ProductPrice;
use App\Models\Setting;
use App\Models\TerminalOrder;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * 端末購入・名刺発注: form → confirm → order as POST → redirect → GET. The confirm page survives a reload,
 * 修正 brings the form back filled in, and the final submit places the order once, from what was confirmed.
 */
class AgentOrderConfirmFlowTest extends TestCase
{
    use RefreshDatabase;

    private Agent $agent;

    private AgentUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->seed(MasterSeeder::class);
        $this->agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::orderBy('sort')->value('id'), 'business_type' => 'corp',
            'company' => '株式会社リンク', 'representative' => '佐藤', 'email' => 'agent@example.com', 'phone' => '03-2222-3333',
            'postal_code' => '150-0001', 'address' => '東京都渋谷区1-1']);
        $this->user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => '佐藤 一郎', 'email' => 'sato@example.com', 'password' => 'correct-horse-42']);
        ProductPrice::updateOrCreate(['item' => 'shipping', 'effective_from' => '2026-12-01'], ['amount_excl_tax' => 1001, 'tax_rate' => '0.1000']);
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => array_merge((array) Setting::get('invoice_issuer', []),
            ['registration_number' => 'T1234567890123', 'bank' => 'サンプル銀行 本店 普通 1234567'])]);
    }

    private function card(array $over = []): array
    {
        return array_merge(['quantity' => 4, 'ship' => 'registered', 'card_name_ja' => '山田 太郎', 'card_name_en' => 'Taro Yamada',
            'card_email' => 'taro.yamada@example.com', 'card_company_ja' => '株式会社サンプル商事', 'card_company_en' => 'Sample Trading Co., Ltd.',
            'card_postal' => '1000001', 'card_address_ja' => '東京都千代田区1-2-3', 'card_address_en' => '1-2-3, Chiyoda-ku, Tokyo'], $over);
    }

    private function token(string $html): string
    {
        $this->assertSame(1, preg_match('/name="draft" value="([^"]+)"/', $html, $m), 'confirm page carries the draft token');

        return $m[1];
    }

    public function test_terminal_order_confirm_is_a_get_page_that_survives_reload_and_back(): void
    {
        $as = $this->actingAs($this->user, 'agent');
        $as->post('/agent/shop/confirm', ['quantity' => '３', 'ship' => 'other', 'ship_name' => '倉庫', 'ship_postal' => '１００ー０００１',
            'ship_address' => '東京都千代田区1-1', 'ship_phone' => '03-1111-2222'])->assertRedirect('/agent/shop/confirm');
        // Reload (GET) works any number of times and shows the same order.
        foreach ([1, 2] as $_) {
            $as->get('/agent/shop/confirm')->assertOk()->assertSee('注文内容の確認')->assertSee('倉庫')->assertSee('〒100-0001')
                ->assertSee('戻って修正')->assertDontSee('name="quantity"', false);
        }
        // 戻って修正 / Back: the form comes back with what was entered.
        $as->get('/agent/shop')->assertOk()->assertSee('value="3"', false)->assertSee('value="倉庫"', false)
            ->assertSee('name="ship" value="other" checked', false);
        $this->assertSame(0, TerminalOrder::count());

        $token = $this->token($as->get('/agent/shop/confirm')->getContent());
        // Fields posted along with the token are ignored: the confirmed draft is what gets ordered.
        $as->post('/agent/orders', ['draft' => $token, 'quantity' => 50])->assertRedirect('/agent/orders/O-0001');
        $o = TerminalOrder::firstOrFail();
        $this->assertSame([3, '倉庫'], [$o->quantity, $o->ship_to['name']]);

        // A double submit (or Back + submit again) does not place a second order.
        $as->post('/agent/orders', ['draft' => $token])->assertRedirect('/agent/orders/O-0001')->assertSessionHas('status', 'このご注文はすでに受け付けています。');
        $this->assertSame(1, TerminalOrder::count());
        // The draft is used up: the confirm page now sends the user back to the form with a message.
        $as->get('/agent/shop/confirm')->assertRedirect('/agent/shop')->assertSessionHas('error');
        $as->get('/agent/shop')->assertOk()->assertDontSee('value="倉庫"', false);
    }

    public function test_terminal_order_with_an_expired_or_foreign_draft_goes_back_to_the_form(): void
    {
        $as = $this->actingAs($this->user, 'agent');
        $as->get('/agent/shop/confirm')->assertRedirect('/agent/shop')->assertSessionHas('error');
        $as->post('/agent/orders', ['draft' => 'not-a-real-token'])->assertRedirect('/agent/shop')->assertSessionHas('error');
        $as->post('/agent/orders', [])->assertRedirect('/agent/shop')->assertSessionHas('error');

        $as->post('/agent/shop/confirm', ['quantity' => 2, 'ship' => 'registered'])->assertRedirect('/agent/shop/confirm');
        $token = $this->token($as->get('/agent/shop/confirm')->getContent());
        // An hour later the confirm page has expired.
        $this->travel(61)->minutes();
        $as->get('/agent/shop/confirm')->assertRedirect('/agent/shop');
        $as->post('/agent/orders', ['draft' => $token])->assertRedirect('/agent/shop')->assertSessionHas('error');
        $this->assertSame(0, TerminalOrder::count());
    }

    public function test_terminal_order_draft_is_checked_again_when_the_order_is_placed(): void
    {
        $as = $this->actingAs($this->user, 'agent');
        $as->post('/agent/shop/confirm', ['quantity' => 1, 'ship' => 'registered'])->assertRedirect('/agent/shop/confirm');
        $token = $this->token($as->get('/agent/shop/confirm')->getContent());
        // The registered address lost its prefecture in the meantime: no order, back to the form with the reason.
        $this->agent->update(['address' => 'Seoul']);
        $this->user->unsetRelation('agent');
        $as->post('/agent/orders', ['draft' => $token])->assertRedirect('/agent/shop')->assertSessionHasErrors('ship');
        $this->assertSame(0, TerminalOrder::count());
    }

    public function test_business_card_confirm_reload_fix_and_single_order(): void
    {
        $as = $this->actingAs($this->user, 'agent');
        $as->post('/agent/business-cards/order/confirm', $this->card(['quantity' => 30]))->assertRedirect('/agent/business-cards/order/confirm');
        $page = $as->get('/agent/business-cards/order/confirm')->assertOk()
            ->assertSee('こちらで購入で間違い無いですか？')->assertSee('Taro Yamada')->assertSee('¥35,400')->assertSee('修正する');
        $as->get('/agent/business-cards/order/confirm')->assertOk()->assertSee('Taro Yamada');   // reload
        // 修正する (a link now): the card form and its preview are filled from what was entered.
        $as->get('/agent/business-cards/order')->assertOk()->assertSee('value="Taro Yamada"', false)->assertSee('value="30"', false)
            ->assertSee('名刺のイメージ')->assertDontSee('右の名刺のイメージ');
        $as->get('/agent/business-cards/order/back')->assertRedirect('/agent/business-cards/order');

        $token = $this->token($page->getContent());
        $as->post('/agent/business-cards', ['draft' => $token])->assertRedirect('/agent/business-cards/BC-0001');
        $as->post('/agent/business-cards', ['draft' => $token])->assertRedirect('/agent/business-cards/BC-0001');
        $this->assertSame(1, BusinessCardOrder::count());
        $this->assertSame([30, 'Taro Yamada'], [BusinessCardOrder::first()->quantity, BusinessCardOrder::first()->card['name_en']]);
    }

    public function test_business_card_draft_belongs_to_the_session_that_confirmed_it(): void
    {
        $this->actingAs($this->user, 'agent')->post('/agent/business-cards/order/confirm', $this->card())->assertRedirect();
        $token = $this->token($this->actingAs($this->user, 'agent')->get('/agent/business-cards/order/confirm')->getContent());
        // Another login (new session) cannot use the token.
        $this->flushSession();
        $this->actingAs($this->user, 'agent')->post('/agent/business-cards', ['draft' => $token])
            ->assertRedirect('/agent/business-cards/order')->assertSessionHas('error');
        $this->assertSame(0, BusinessCardOrder::count());
    }

    public function test_validation_errors_stay_on_the_form(): void
    {
        $this->actingAs($this->user, 'agent')->from('/agent/business-cards/order')
            ->post('/agent/business-cards/order/confirm', $this->card(['card_name_en' => '山田']))
            ->assertRedirect('/agent/business-cards/order')->assertSessionHasErrors('card_name_en');
        $this->actingAs($this->user, 'agent')->get('/agent/business-cards/order/confirm')->assertRedirect('/agent/business-cards/order');
    }
}
