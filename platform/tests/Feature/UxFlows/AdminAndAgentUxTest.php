<?php

namespace Tests\Feature\UxFlows;

use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\MerchantChangeRequest;
use App\Models\MerchantUser;
use App\Models\MonthClose;
use App\Models\Terminal;
use App\Models\TerminalOrder;
use App\Models\TerminalShipment;
use App\Models\TermsVersion;
use App\Support\Tracking;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Admin dashboard and reviews, terminal serials, the agent's shipment and referral URL pages, and small wording fixes. */
class AdminAndAgentUxTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    private Agent $agent;

    private AgentUser $agentUser;

    private Merchant $merchant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->seed(MasterSeeder::class);
        Mail::fake();
        $this->admin = AdminUser::create(['name' => '佐藤', 'email' => 'admin@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->agent = Agent::create(['code' => 'A-001', 'agent_rank_id' => AgentRank::orderBy('sort')->value('id'), 'business_type' => 'corp',
            'company' => '株式会社リンク', 'representative' => 'x', 'email' => 'agent@example.com', 'phone' => '03-0000-0000']);
        $this->agentUser = AgentUser::create(['agent_id' => $this->agent->id, 'name' => '佐藤', 'email' => 'agent@example.com', 'password' => 'correct-horse-42']);
        $this->merchant = Merchant::create(['code' => 'M-0001', 'agent_id' => $this->agent->id, 'business_type' => 'corp', 'company' => '株式会社朝凪',
            'store_name' => 'カフェ朝凪', 'industry' => 'food', 'usage' => 'terminal', 'representative' => '山田', 'email' => 'shop@example.com',
            'phone' => '03-0000-0000', 'postal_code' => '100-0001', 'address' => '東京都千代田区1-1', 'enabled_currencies' => ['BTC']]);
    }

    private function requester(): int
    {
        return MerchantUser::firstOrCreate(['email' => 'owner@example.com'], ['merchant_id' => $this->merchant->id, 'name' => '山田', 'password' => 'correct-horse-42'])->id;
    }

    public function test_admin_dashboard_puts_open_items_first_and_hides_zero_rows(): void
    {
        // Nothing to do (last month's rates confirmed).
        MonthClose::forceCreate(['period' => now()->subMonthNoOverflow()->format('Y-m'), 'status' => 'confirmed', 'rates' => [], 'rates_fetched_at' => now(), 'confirmed_at' => now()]);
        $html = $this->actingAs($this->admin, 'admin')->get('/admin')->assertOk()->assertSee('対応が必要なものはありません。')
            ->assertSee('すべての項目を表示（0件を含む）')->getContent();
        $this->assertLessThan(strpos($html, '今月の決済件数'), strpos($html, '対応が必要なもの'));

        MerchantChangeRequest::create(['merchant_id' => $this->merchant->id, 'requested_by' => $this->requester(), 'fields' => ['store_name' => ['カフェ朝凪', '新店名']]]);
        $html = $this->actingAs($this->admin, 'admin')->get('/admin')->assertOk()->assertDontSee('対応が必要なものはありません。')->getContent();
        $top = substr($html, strpos($html, 'data-todo'), strpos($html, '<details') - strpos($html, 'data-todo'));
        $this->assertStringContainsString('加盟店の変更申請 1件', $top);
        $this->assertStringNotContainsString('未照合の入金', $top);   // a zero row is not in the box
        $this->assertStringContainsString('未照合の入金 0件', $html);  // but is in "show all"
    }

    public function test_review_judgements_start_empty(): void
    {
        $terms = TermsVersion::create(['kind' => 'merchant', 'version' => '第1.0版', 'body' => '本文', 'effective_at' => now()->subDay()]);
        $app = MerchantApplication::forceCreate(['public_id' => 'R-1001', 'status' => 'review', 'business_type' => 'corp', 'company' => '凪', 'store_name' => '凪',
            'industry' => 'beauty', 'usage' => 'both', 'representative' => '山田', 'email' => 'a@example.com', 'phone' => '03-0000-0000', 'address' => '東京都',
            'terms_version_id' => $terms->id, 'terms_agreed_at' => now(), 'submitted_at' => now()]);
        $page = $this->actingAs($this->admin, 'admin')->get('/admin/reviews/R-1001')->assertOk()->assertSee('ステップ2：審査');
        $html = $page->getContent();
        foreach (['screening', 'industry_check'] as $f) {
            $this->assertMatchesRegularExpression('/<select id="f-'.$f.'" name="'.$f.'" required[^>]*>\s*<option value="" selected>選択してください<\/option>/', $html, $f);
            $this->assertDoesNotMatchRegularExpression('/name="'.$f.'".*?<option value="ok" selected/s', $html, $f);
        }
        // An untouched form is refused.
        $this->actingAs($this->admin, 'admin')->post('/admin/reviews/R-1001/screen', [])->assertSessionHasErrors(['screening', 'industry_check']);
        $this->assertSame('review', $app->fresh()->status);
        // The agent review uses the same empty-first selects.
        $view = file_get_contents(resource_path('views/admin/agent-reviews/show.blade.php'));
        $this->assertStringContainsString('選択してください', $view);
        $this->assertStringNotContainsString('<x-select name="screening"', $view);
    }

    public function test_change_request_decisions_ask_first(): void
    {
        $c = MerchantChangeRequest::create(['merchant_id' => $this->merchant->id, 'requested_by' => $this->requester(), 'fields' => ['store_name' => ['カフェ朝凪', '新店名']]]);
        $this->actingAs($this->admin, 'admin')->get('/admin/reviews/changes/'.$c->id)->assertOk()
            ->assertSee('data-confirm="この変更申請を承認し', false)->assertSee('data-confirm="この変更申請を却下', false);
        $view = file_get_contents(resource_path('views/admin/agent-reviews/change.blade.php'));
        $this->assertSame(2, substr_count($view, 'data-confirm="この変更申請を'));
    }

    public function test_terminal_serials_are_unique_regardless_of_case(): void
    {
        $this->actingAs($this->admin, 'admin')->post('/admin/terminals', ['serials' => "Z108ABC\n"])->assertSessionHas('status');
        $this->actingAs($this->admin, 'admin')->post('/admin/terminals', ['serials' => 'z108abc'])->assertSessionHasErrors('serial_list.0');
        $this->actingAs($this->admin, 'admin')->post('/admin/terminals', ['serials' => "NEW1\nnew1"])->assertSessionHasErrors('serial_list.1');
        $this->assertSame(1, Terminal::count());
        // Search finds it in any case.
        $this->actingAs($this->admin, 'admin')->get('/admin/terminals?q=z108abc')->assertOk()->assertSee('Z108ABC');
        // Editing another unit to a case variant is refused.
        $t2 = Terminal::create(['serial' => 'OTHER', 'device_no' => Terminal::nextDeviceNo()]);
        $this->actingAs($this->admin, 'admin')->put('/admin/terminals/'.$t2->getRouteKey(), ['serial' => 'z108ABC'])->assertSessionHasErrors('serial');
    }

    private function shipment(int $qty, array $serials): TerminalShipment
    {
        $o = TerminalOrder::create(['number' => TerminalOrder::nextNumber(), 'agent_id' => $this->agent->id, 'quantity' => count($serials), 'lines' => [], 'taxes' => [],
            'subtotal_jpy' => 0, 'tax_jpy' => 0, 'total_jpy' => 0, 'ship_to' => [], 'issuer' => [], 'issued_on' => today(), 'due_on' => today(), 'status' => 'delivered']);
        foreach ($serials as $s) {
            Terminal::create(['serial' => $s, 'device_no' => Terminal::nextDeviceNo(), 'owner_agent_id' => $this->agent->id, 'terminal_order_id' => $o->id]);
        }
        $this->actingAs($this->admin, 'admin')->post('/admin/shipping', ['merchant_code' => 'M-0001', 'quantity' => $qty, 'due_on' => '2026-12-17'])->assertSessionHas('status');

        return TerminalShipment::latest('id')->firstOrFail();
    }

    public function test_shipping_one_unit_uses_radios_asks_first_and_links_the_tracking_page(): void
    {
        $s = $this->shipment(1, ['S1', 'S2']);
        $this->actingAs($this->agentUser, 'agent')->get('/agent/shipments/'.$s->number)->assertOk()
            ->assertSee('type="radio" name="terminal_ids[]"', false)->assertDontSee('type="checkbox" name="terminal_ids[]"', false)
            ->assertSee('data-confirm="カフェ朝凪 への出荷登録', false)->assertSee('1台を選ぶ');
        $id = Terminal::where('serial', 'S1')->value('id');
        $this->actingAs($this->agentUser, 'agent')->post('/agent/shipments/'.$s->number.'/ship', ['shipped_on' => '2026-12-10', 'carrier' => 'ヤマト運輸',
            'tracking_no' => '1234-5678-9012', 'terminal_ids' => [$id]])->assertRedirect('/agent/stock');
        $this->actingAs($this->agentUser, 'agent')->get('/agent/shipments/'.$s->number)->assertOk()
            ->assertSee('https://toi.kuronekoyamato.co.jp/cgi-bin/tneko?number00=1&amp;number01=123456789012', false)->assertSee('配送状況を確認');

        $s2 = $this->shipment(2, ['S3', 'S4']);
        $this->actingAs($this->agentUser, 'agent')->get('/agent/shipments/'.$s2->number)->assertOk()->assertSee('type="checkbox" name="terminal_ids[]"', false);
    }

    public function test_tracking_links_only_for_numbers_that_fit_the_carrier(): void
    {
        $this->assertStringStartsWith('https://toi.kuronekoyamato.co.jp/', Tracking::url('ヤマト運輸', '１２３４－５６７８－９０１２'));
        $this->assertNull(Tracking::url('ヤマト運輸', '12345'));
        $this->assertStringEndsWith('okurijoNo=123456789012', Tracking::url('佐川急便', '1234 5678 9012'));
        $this->assertStringEndsWith('reqCodeNo1=EJ123456789JP', Tracking::url('日本郵便', 'ej123456789jp'));
        $this->assertStringEndsWith('reqCodeNo1=12345678901', Tracking::url('日本郵便', '1234-5678-901'));
        $this->assertNull(Tracking::url('西濃運輸', '123456789012'));
        $this->assertNull(Tracking::url('その他', '123456789012'));
        $this->assertNull(Tracking::url(null, null));
        $this->assertNull(Tracking::url('ヤマト運輸', '<script>1</script>'));
    }

    public function test_referral_urls_are_cards_with_copy_share_and_qr(): void
    {
        $html = $this->actingAs($this->agentUser, 'agent')->get('/agent/urls')->assertOk()
            ->assertSee('data-share=', false)->assertSee('QRコードを画像で保存')->getContent();
        $this->assertSame(4, substr_count($html, 'data-urlcard'));
        $this->assertSame(4, preg_match_all('/<div class="qr"[^>]*>\s*(<\?xml[^>]*>\s*)?<svg/', $html));
        $this->assertStringContainsString('ref=A-001&amp;type=terminal', $html);
    }

    public function test_wording_fixes(): void
    {
        $manuals = file_get_contents(config_path('manuals.php'));
        $this->assertStringNotContainsString('左のメニュー', $manuals);
        $this->get('/merchant/login')->assertOk()->assertSee("sessionStorage.getItem('mp:login-id')", false);
        $this->get('/merchant/reset-password/x?email=a@example.com&invite=1')->assertOk()->assertSee('data-remember-login', false);
    }
}
