<?php

namespace Tests\Feature\Input;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentChangeRequest;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\BusinessCardOrder;
use App\Models\Merchant;
use App\Models\ProductPrice;
use App\Models\Setting;
use App\Models\Terminal;
use App\Models\TerminalOrder;
use App\Models\TerminalShipment;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Agent and admin portal forms filled in on a Japanese phone keyboard. */
class AgentAndAdminInputTest extends TestCase
{
    use RefreshDatabase;

    private Agent $agent;

    private AgentUser $user;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->seed(MasterSeeder::class);
        Mail::fake();
        Storage::fake('local');
        $this->agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::orderBy('sort')->value('id'), 'business_type' => 'corp',
            'company' => '株式会社リンク', 'representative' => '佐藤', 'email' => 'agent@example.com', 'phone' => '03-2222-3333',
            'postal_code' => '150-0001', 'address' => '東京都渋谷区1-1']);
        $this->user = AgentUser::create(['agent_id' => $this->agent->id, 'name' => '佐藤', 'email' => 'agent@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
        $this->admin = AdminUser::create(['name' => '管理', 'email' => 'admin@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        ProductPrice::updateOrCreate(['item' => 'shipping', 'effective_from' => '2026-12-01'], ['amount_excl_tax' => 1001, 'tax_rate' => '0.1000']);
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => array_merge((array) Setting::get('invoice_issuer', []),
            ['registration_number' => 'T1234567890123', 'bank' => 'サンプル銀行 本店 普通 1234567'])]);
    }

    public function test_agent_profile_registration_number_without_t_and_full_width_phone(): void
    {
        $this->actingAs($this->user, 'agent')->post('/agent/profile/change', ['company' => '株式会社リンク', 'representative' => '佐藤', 'email' => 'ＡＧＥＮＴ＠example.com',
            'phone' => '０３－２２２２－３３３３', 'postal_code' => '１５０００１１', 'address' => '東京都渋谷区1-1', 'invoice_registration_number' => '1234 5678 90123'])
            ->assertRedirect('/agent/profile');
        $c = AgentChangeRequest::firstOrFail();
        // phone and e-mail are the same as before once normalized: only the real changes are requested
        $this->assertSame(['postal_code', 'invoice_registration_number'], array_keys($c->fields));
        $this->assertSame(['150-0011', 'T1234567890123'], [$c->fields['postal_code'][1], $c->fields['invoice_registration_number'][1]]);
    }

    public function test_business_card_order_typed_on_a_phone(): void
    {
        $this->actingAs($this->user, 'agent')->post('/agent/business-cards', ['quantity' => '４', 'ship' => 'other', 'card_name_ja' => '山田 太郎', 'card_name_en' => 'Taro Yamada',
            'card_email' => 'ｔａｒｏ．ｙａｍａｄａ＠ｅｘａｍｐｌｅ．ｃｏｍ', 'card_company_ja' => '株式会社サンプル商事', 'card_company_en' => 'Sample Trading',
            'card_postal' => '１００ー０００１', 'card_address_ja' => '東京都千代田区1-2-3', 'card_address_en' => '1-2-3 Chiyoda-ku, Tokyo',
            'ship_name' => '　倉庫　', 'ship_postal' => '〒100 0001', 'ship_address' => '東京都千代田区1-1', 'ship_phone' => '０３ー１１１１ー２２２２'])
            ->assertSessionHasNoErrors()->assertRedirect('/agent/business-cards/BC-0001');
        $o = BusinessCardOrder::firstOrFail();
        $this->assertSame([4, 'taro.yamada@example.com', '100-0001'], [$o->quantity, $o->card['email'], $o->card['postal']]);
        $this->assertSame(['倉庫', '100-0001', '03-1111-2222'], [$o->ship_to['name'], $o->ship_to['postal'], $o->ship_to['phone']]);
    }

    public function test_terminal_order_quantity_full_width(): void
    {
        $this->actingAs($this->user, 'agent')->post('/agent/orders', ['quantity' => '３', 'ship' => 'registered'])->assertSessionHasNoErrors();
        $this->assertSame(3, TerminalOrder::firstOrFail()->quantity);
    }

    public function test_admin_shipment_tracking_and_serials_typed_on_a_phone(): void
    {
        Merchant::create(['code' => 'M-0001', 'agent_id' => $this->agent->id, 'business_type' => 'corp', 'company' => '株式会社朝凪', 'store_name' => 'カフェ朝凪',
            'industry' => 'food', 'usage' => 'terminal', 'representative' => '山田', 'email' => 'shop@example.com', 'phone' => '03-0000-0000',
            'postal_code' => '100-0001', 'address' => '東京都千代田区1-1', 'enabled_currencies' => ['BTC']]);
        // "ｍ１" is M-0001
        $this->actingAs($this->admin, 'admin')->post('/admin/shipping', ['merchant_code' => 'ｍ１', 'quantity' => '２', 'due_on' => '2026-12-17'])->assertSessionHas('status');
        $this->assertSame(2, TerminalShipment::firstOrFail()->quantity);

        // Serials pasted full-width or with spaces, one per line.
        $this->actingAs($this->admin, 'admin')->post('/admin/terminals', ['serials' => "ＺＣＳ１０８－０００１\n zcs108 - 0002 \n\u{3000}\n"])->assertSessionHasNoErrors();
        $this->assertSame(['ZCS108-0001', 'zcs108-0002'], Terminal::orderBy('id')->pluck('serial')->all());

        // Tracking number on an order shipment
        $this->actingAs($this->user, 'agent')->post('/agent/orders', ['quantity' => '1', 'ship' => 'registered']);
        $o = TerminalOrder::firstOrFail();
        $o->update(['status' => 'preparing']);
        Terminal::create(['serial' => 'S-1', 'device_no' => Terminal::nextDeviceNo(), 'owner_agent_id' => $this->agent->id, 'terminal_order_id' => $o->id]);
        $this->actingAs($this->admin, 'admin')->post('/admin/terminal-orders/'.$o->number.'/ship', ['carrier' => 'ヤマト運輸', 'tracking_no' => '１２３４ー５６７８ー９０１２ '])
            ->assertSessionHas('status');
        $this->assertSame('1234-5678-9012', $o->fresh()->tracking_no);
    }

    public function test_admin_search_filters_accept_full_width_codes(): void
    {
        Merchant::create(['code' => 'M-0001', 'business_type' => 'corp', 'company' => '株式会社朝凪', 'store_name' => 'カフェ朝凪',
            'industry' => 'food', 'usage' => 'terminal', 'representative' => '山田', 'email' => 'shop@example.com', 'phone' => '03-0000-0000', 'enabled_currencies' => ['BTC']]);
        Merchant::create(['code' => 'M-0002', 'business_type' => 'corp', 'company' => '株式会社夕凪', 'store_name' => 'カフェ夕凪',
            'industry' => 'food', 'usage' => 'terminal', 'representative' => '山田', 'email' => 'shop2@example.com', 'phone' => '03-0000-0000', 'enabled_currencies' => ['BTC']]);
        $this->actingAs($this->admin, 'admin')->get('/admin/merchants?q='.urlencode('ｍー０００１'))->assertOk()->assertSee('カフェ朝凪')->assertDontSee('カフェ夕凪');
        $this->actingAs($this->admin, 'admin')->get('/admin/merchants?q='.urlencode('夕凪'))->assertOk()->assertSee('カフェ夕凪')->assertDontSee('カフェ朝凪');
    }
}
