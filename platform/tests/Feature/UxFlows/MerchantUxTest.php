<?php

namespace Tests\Feature\UxFlows;

use App\Http\Controllers\Merchant\TerminalController;
use App\Models\AuditLog;
use App\Models\MerchantChangeRequest;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\Terminal;
use App\Models\TerminalActivationKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/** Merchant portal: first-run checklist, today's figures, phone-friendly lists and the profile's pending values. */
class MerchantUxTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'owner@example.com', 'password' => 'correct-horse-42']);
    }

    public function test_a_new_merchant_sees_the_setup_checklist_until_wallet_and_terminal_are_done(): void
    {
        MerchantWallet::query()->delete();
        $this->merchant->update(['usage' => 'both']);
        $page = $this->actingAs($this->owner, 'merchant')->get('/merchant')->assertOk()->assertSee('はじめにやること')
            ->assertSeeInOrder(['① ウォレット登録', '② 決済の設定確認', '③ 端末のアクティベート', '④ 二段階認証（認証アプリ・任意）'])
            ->assertSee('決済モード（ノーマル）・利用料の負担（加盟店）')->assertSee('先にウォレットを登録してください')
            ->assertDontSee('月次請求の機能と合わせて表示します');
        $this->assertStringContainsString('href="'.route('merchant.wallets.index').'"', $page->getContent());

        // ① done: "登録済み 2 通貨"
        MerchantWallet::create(['merchant_id' => $this->merchant->id, 'currency' => 'BTC', 'address' => 'bc1qtest']);
        MerchantWallet::create(['merchant_id' => $this->merchant->id, 'currency' => 'XRP', 'address' => 'rXRPaddr']);
        $this->actingAs($this->owner, 'merchant')->get('/merchant')->assertSee('登録済み 2 通貨')->assertSee('はじめにやること');

        // ② done when the settings are saved, even unchanged.
        $m = $this->merchant->fresh();
        $this->actingAs($this->owner, 'merchant')->put('/merchant/settings', ['payment_mode' => $m->payment_mode, 'fee_payer' => $m->fee_payer,
            'enabled_currencies' => $m->enabled_currencies])->assertSessionHas('status', '変更はありませんでした。');
        $this->assertTrue(AuditLog::where('action', 'merchant.settings_confirmed')->exists());
        $this->actingAs($this->owner, 'merchant')->get('/merchant')->assertSee('data-setup="settings"><span class="st ok">完了', false);

        // ③ done: the box goes away.
        Terminal::create(['serial' => 'Z1', 'device_no' => Terminal::nextDeviceNo(), 'merchant_id' => $this->merchant->id, 'status' => 'active', 'activated_at' => now()]);
        $this->actingAs($this->owner, 'merchant')->get('/merchant')->assertOk()->assertDontSee('はじめにやること');
    }

    public function test_an_online_only_merchant_has_no_terminal_step_and_can_close_the_box(): void
    {
        MerchantWallet::query()->delete();
        $this->merchant->update(['usage' => 'online']);
        $this->actingAs($this->owner, 'merchant')->get('/merchant')->assertSee('はじめにやること')->assertDontSee('端末のアクティベート');
        $this->actingAs($this->owner, 'merchant')->post('/merchant/setup/hide')->assertRedirect('/merchant');
        $this->owner->refresh();
        $this->actingAs($this->owner, 'merchant')->get('/merchant')->assertDontSee('id="setupT"', false);
        // Per user: another user of the same merchant still sees it.
        $staff = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '鈴木', 'email' => 'staff@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $this->actingAs($staff, 'merchant')->get('/merchant')->assertSee('はじめにやること');
    }

    public function test_no_activation_key_without_a_wallet(): void
    {
        MerchantWallet::query()->delete();
        $this->actingAs($this->owner, 'merchant')->get('/merchant/terminals')->assertOk()->assertSee('data-no-wallet', false)
            ->assertSee('ウォレットを登録する')->assertSee('disabled>＋ アクティベートキーを発行', false);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/terminals/key')->assertRedirect('/merchant/terminals')
            ->assertSessionHas('error', TerminalController::NO_WALLET);
        $this->assertSame(0, TerminalActivationKey::count());

        MerchantWallet::create(['merchant_id' => $this->merchant->id, 'currency' => 'BTC', 'address' => 'bc1qtest']);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/terminals/key')->assertSessionHas('activation_key');
        // A stopped wallet does not count.
        MerchantWallet::query()->update(['status' => 'inactive']);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/terminals/key')->assertSessionHas('error');
    }

    public function test_dashboard_shows_today_and_this_month_in_billed_yen(): void
    {
        foreach ([['2026-12-10 09:00', 1500], ['2026-12-10 11:00', 2500], ['2026-12-03 10:00', 7000]] as [$at, $yen]) {
            $p = $this->pay(['amount_jpy' => $yen, 'currency' => 'BTC']);
            $p->forceFill(['status' => 'confirmed', 'received_amount' => '0.0001', 'confirmed_at' => Carbon::parse($at)])->save();
        }
        $res = $this->actingAs($this->owner, 'merchant')->get('/merchant')->assertOk()
            ->assertSee('本日の決済（完了）')->assertSee('請求額の合計')->assertSee('利用料・請求書');
        $html = $res->getContent();
        $sum = Payment::where('merchant_id', $this->merchant->id)->whereDate('confirmed_at', '2026-12-10')->sum('total_jpy');
        $all = Payment::where('merchant_id', $this->merchant->id)->whereNotNull('confirmed_at')->sum('total_jpy');
        $this->assertStringContainsString('2件', $html);
        $this->assertStringContainsString('売上 ¥'.number_format($sum), $html);
        $this->assertStringContainsString('売上 ¥'.number_format($all), $html);
    }

    public function test_payment_rows_open_the_detail_and_show_amount_and_status_for_phones(): void
    {
        $p = $this->pay(['amount_jpy' => 4321, 'currency' => 'BTC']);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/payments')->assertOk()
            ->assertSee('data-href="'.route('merchant.payments.show', $p).'"', false)
            ->assertSee('<span class="pl-sub"><b>¥4,321</b>', false)->assertSee('css/portal-extra.css', false);
    }

    public function test_profile_shows_the_requested_values_and_warns_about_terminals(): void
    {
        Terminal::create(['serial' => 'Z1', 'device_no' => Terminal::nextDeviceNo(), 'merchant_id' => $this->merchant->id, 'status' => 'active', 'activated_at' => now()]);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/profile/change')->assertOk()
            ->assertSee('ご利用中の端末が1台あります')->assertSee('data-show-when="usage:online"', false);

        MerchantChangeRequest::create(['merchant_id' => $this->merchant->id, 'requested_by' => $this->owner->id,
            'fields' => ['store_name' => ['テスト店', '新しい店名'], 'usage' => ['terminal', 'online']]]);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/profile')->assertOk()
            ->assertSee('申請中の新しい値：新しい店名')->assertSee('申請中の新しい値：オンラインのみ');
    }

    public function test_online_only_merchants_get_no_terminal_warning(): void
    {
        $this->merchant->update(['usage' => 'online']);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/profile/change')->assertOk()->assertDontSee('ご利用中の端末が');
    }

    public function test_the_merchant_sees_the_full_address_of_links_and_invoices_they_sent(): void
    {
        $this->merchant->update(['usage' => 'both']);
        $link = PaymentLink::create(['merchant_id' => $this->merchant->id, 'number' => 'L-0001', 'token' => str_repeat('a', 32), 'title' => '講座',
            'amount_jpy' => 1000, 'customer_email' => 'kana@example.com', 'expires_at' => now()->addDays(7)]);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/links')->assertOk()->assertSee('kana@example.com')->assertDontSee('k***@');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/links/'.$link->getRouteKey())->assertOk()->assertSee('kana@example.com');
        // The customer's own page never shows it (the address is the merchant's business, not the payer's display).
        $this->get('/l/'.$link->token)->assertDontSee('kana@example.com');
    }

    public function test_security_accepts_phone_typed_password_and_code(): void
    {
        // A full-width current password and a full-width new password (stored half-width, so a PC keyboard works).
        $this->actingAs($this->owner, 'merchant')->from('/merchant/security')->put('/merchant/security/password', [
            'current_password' => 'ｃｏｒｒｅｃｔ－ｈｏｒｓｅ－４２', 'password' => 'ｂｒａｎｄ－ｎｅｗ－ｐａｓｓ－７７', 'password_confirmation' => 'ｂｒａｎｄ－ｎｅｗ－ｐａｓｓ－７７',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('brand-new-pass-77', $this->owner->fresh()->password));
        // Wrong stays wrong.
        $this->actingAs($this->owner, 'merchant')->from('/merchant/security')->put('/merchant/security/password', [
            'current_password' => 'ｃｏｒｒｅｃｔ－ｈｏｒｓｅ－４３', 'password' => 'another-pass-88', 'password_confirmation' => 'another-pass-88',
        ])->assertSessionHasErrors('current_password');

        // The app code with full-width digits and a space reaches the TOTP check (here: a wrong code → its own message, not "6桁").
        $this->actingAs($this->owner, 'merchant')->from('/merchant/security')->post('/merchant/security/totp')->assertRedirect();
        $this->actingAs($this->owner, 'merchant')->from('/merchant/security')->post('/merchant/security/totp/confirm', ['code' => '１２３ ４５６'])
            ->assertSessionHasErrors(['code' => 'コードが正しくありません。アプリに表示されている最新のコードを入力してください。']);
    }

    public function test_two_factor_page_offers_the_backup_code_switch_only_to_app_users(): void
    {
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => 'correct-horse-42']);
        $this->get('/merchant/two-factor')->assertOk()->assertDontSee('バックアップコードを使う')->assertDontSee('abcde-12345')->assertSee('確認コード（6桁）');

        $this->owner->twoFactor()->fill(['method' => 'totp', 'totp_secret' => 'JBSWY3DPEHPK3PXP', 'totp_confirmed_at' => now()])->save();
        $this->flushSession();
        $this->post('/merchant/login', ['login' => 'owner@example.com', 'password' => 'correct-horse-42']);
        $this->get('/merchant/two-factor')->assertOk()->assertSee('バックアップコードを使う')->assertSee('data-backup-code', false)->assertSee('abcde-12345');
    }

    public function test_invoice_lines_are_cards_on_a_phone_and_keep_what_the_script_uses(): void
    {
        $this->merchant->update(['usage' => 'both']);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/invoices/create')->assertOk()
            ->assertSee('data-inv-form', false)->assertSee('data-lines', false)->assertSee('<tr data-line>', false)->assertSee('data-amount', false)
            ->assertSee('data-remove-line', false)->assertSee('data-add-line', false)->assertSee('class="inv-lines"', false)
            ->assertSee('data-label="品目"', false)->assertSee('css/portal-extra.css', false);
        $this->assertFileExists(public_path('css/portal-extra.css'));
    }
}
