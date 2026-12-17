<?php

namespace Tests\Feature\Portal;

use App\Mail\SecurityNoticeMail;
use App\Mail\WalletCodeMail;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\ExchangeAddress;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Terminal;
use App\Models\TerminalActivationKey;
use App\Models\TerminalToken;
use App\Services\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class MerchantScreensTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $owner;

    private const BTC = 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMerchant();
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'owner@example.com', 'password' => 'correct-horse-42']);
    }

    private function other(): Merchant
    {
        return Merchant::create($this->merchant->only(['business_type', 'company', 'industry', 'usage', 'representative', 'email', 'phone', 'enabled_currencies'])
            + ['code' => 'M-0002', 'store_name' => '別の店']);
    }

    public function test_payment_list_and_detail_show_only_this_merchant(): void
    {
        $mine = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $other = $this->other();
        MerchantWallet::create(['merchant_id' => $other->id, 'currency' => 'BTC', 'address' => 'bc1qother']);
        $theirs = app(PaymentService::class)->create($other, ['amount_jpy' => 2000, 'currency' => 'BTC'], 'terminal');

        $this->actingAs($this->owner, 'merchant')->get('/merchant/payments')->assertOk()
            ->assertSee($mine->public_id)->assertDontSee($theirs->public_id)->assertSee('入金待ち');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/payments?tab=confirmed')->assertOk()->assertDontSee($mine->public_id);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/payments?currency=ETH')->assertOk()->assertDontSee($mine->public_id);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/payments/'.$mine->public_id)->assertOk()->assertSee('bc1qtest');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/payments/'.$theirs->public_id)->assertNotFound();
    }

    public function test_detail_shows_transactions_and_the_timeline(): void
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $p->transactions()->create(['tx_hash' => str_repeat('ab', 32), 'amount' => $p->crypto_amount, 'from_address' => 'bc1qsender000000000000', 'confirmations' => 0, 'detected_at' => now()]);
        $p->moveTo('detected', 'chain', ['received_amount' => $p->crypto_amount, 'detected_at' => now()]);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/payments/'.$p->public_id)->assertOk()
            ->assertSee('https://mempool.space/tx/'.str_repeat('ab', 32), false)->assertSee('承認待ち')->assertSee('ブロックチェーン')
            ->assertDontSee('この決済を取り消す');
    }

    public function test_cancel_before_detection_only(): void
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/payments/'.$p->public_id.'/cancel')->assertRedirect();
        $this->assertSame('canceled', $p->fresh()->status);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/payments/'.$p->public_id.'/cancel')->assertSessionHasErrors('cancel');
    }

    /** Runs step 2 and returns the e-mailed code. */
    private function startWallet(string $currency, array $input): ?string
    {
        $code = null;
        $this->actingAs($this->owner, 'merchant')->post("/merchant/wallets/{$currency}/check", $input);
        Mail::assertSent(WalletCodeMail::class, function (WalletCodeMail $m) use (&$code) {
            $code = $m->code;

            return true;
        });

        return $code;
    }

    public function test_one_wallet_serves_several_merchants_and_payments_stay_apart(): void
    {
        Mail::fake();
        $other = $this->other();
        MerchantWallet::create(['merchant_id' => $other->id, 'currency' => 'BTC', 'address' => self::BTC]);

        $code = $this->startWallet('BTC', ['address' => self::BTC]);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/wallets/BTC/confirm')->assertOk()->assertSee('他の加盟店（店舗）でも登録されているアドレスです');
        $this->actingAs($this->owner, 'merchant')->post('/merchant/wallets/BTC', ['code' => $code, 'own_wallet' => 1, 'understood' => 1])->assertRedirect('/merchant/wallets');
        $this->assertSame(self::BTC, MerchantWallet::activeFor($this->merchant->id, 'BTC')->address);

        // Same address, same yen amount, two merchants: each payment gets its own exact amount.
        $amounts = collect(range(1, 6))->map(fn ($i) => app(PaymentService::class)->create($i % 2 ? $this->merchant : $other, ['amount_jpy' => 1000, 'currency' => 'BTC'], 'terminal'))
            ->each(fn ($p) => $this->assertSame(self::BTC, $p->pay_to_address))->map(fn ($p) => $p->crypto_amount);
        $this->assertSame(6, $amounts->unique()->count());
    }

    public function test_wallet_change_needs_a_valid_address_the_mailed_code_and_both_declarations(): void
    {
        Mail::fake();
        $this->actingAs($this->owner, 'merchant')->post('/merchant/wallets/BTC/check', ['address' => 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdx'])
            ->assertSessionHasErrors('address');
        Mail::assertNothingSent();

        $code = $this->startWallet('BTC', ['address' => self::BTC]);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/wallets/BTC/confirm')->assertOk()->assertSee(self::BTC);
        Mail::assertSent(WalletCodeMail::class, fn ($m) => ! str_contains($m->render(), self::BTC));   // no address in the mail

        $this->actingAs($this->owner, 'merchant')->post('/merchant/wallets/BTC', ['code' => $code])->assertSessionHasErrors(['own_wallet', 'understood']);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/wallets/BTC', ['code' => '000000', 'own_wallet' => 1, 'understood' => 1])
            ->assertSessionHasErrors('code');
        $this->assertSame('bc1qtest', MerchantWallet::activeFor($this->merchant->id, 'BTC')->address);

        $this->actingAs($this->owner, 'merchant')->post('/merchant/wallets/BTC', ['code' => $code, 'own_wallet' => 1, 'understood' => 1])
            ->assertRedirect('/merchant/wallets');
        $this->assertSame(self::BTC, MerchantWallet::activeFor($this->merchant->id, 'BTC')->address);
        $this->assertSame(1, MerchantWallet::where('merchant_id', $this->merchant->id)->where('currency', 'BTC')->where('status', 'active')->count());
        $this->assertSame('bc1qtest', AuditLog::where('action', 'wallet.registered')->first()->before['address']);
        Mail::assertSent(SecurityNoticeMail::class);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/wallets')->assertOk()->assertSee('bc1qar0s');
    }

    public function test_wallet_code_is_locked_after_five_wrong_tries(): void
    {
        Mail::fake();
        $this->startWallet('BTC', ['address' => self::BTC]);
        for ($i = 0; $i < 4; $i++) {
            $this->actingAs($this->owner, 'merchant')->post('/merchant/wallets/BTC', ['code' => '000000', 'own_wallet' => 1, 'understood' => 1])->assertSessionHasErrors('code');
        }
        $this->actingAs($this->owner, 'merchant')->post('/merchant/wallets/BTC', ['code' => '000000', 'own_wallet' => 1, 'understood' => 1])
            ->assertRedirect('/merchant/wallets/BTC');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/wallets/BTC/confirm')->assertRedirect('/merchant/wallets/BTC');
    }

    public function test_xrp_address_that_requires_a_destination_tag_needs_one(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response(['result' => ['account_data' => ['Flags' => 0x00020000], 'status' => 'success']])]);
        $addr = 'rHb9CJAWyB4rj91VRWn96DkukG4bwdtyTh';
        $this->actingAs($this->owner, 'merchant')->post('/merchant/wallets/XRP/check', ['address' => $addr])->assertSessionHasErrors('destination_tag');
        $code = $this->startWallet('XRP', ['address' => $addr, 'destination_tag' => 12345]);
        $this->actingAs($this->owner, 'merchant')->post('/merchant/wallets/XRP', ['code' => $code, 'own_wallet' => 1, 'understood' => 1]);
        $w = MerchantWallet::activeFor($this->merchant->id, 'XRP');
        $this->assertTrue($w->tag_required);
        $this->assertSame(12345, (int) $w->destination_tag);
    }

    public function test_staff_users_can_view_but_not_change(): void
    {
        $staff = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '鈴木', 'email' => 'staff@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $this->actingAs($staff, 'merchant')->get('/merchant/wallets')->assertOk()->assertDontSee('/merchant/wallets/BTC"', false);
        $this->actingAs($staff, 'merchant')->get('/merchant/wallets/BTC')->assertForbidden();
        $this->actingAs($staff, 'merchant')->post('/merchant/wallets/BTC/check', ['address' => self::BTC])->assertForbidden();
        $this->actingAs($staff, 'merchant')->post('/merchant/terminals/key')->assertForbidden();
    }

    public function test_activation_key_is_shown_once_and_works_on_the_terminal(): void
    {
        $page = $this->actingAs($this->owner, 'merchant')->followingRedirects()->post('/merchant/terminals/key')->assertOk();
        preg_match('/ACT-[A-Z2-9]{4}-[A-Z2-9]{4}/', $page->getContent(), $m);
        $this->assertNotEmpty($m);
        $this->assertSame($this->owner->id, TerminalActivationKey::first()->issued_by);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/terminals')->assertDontSee($m[0]);

        $this->postJson('/api/terminal/v1/activate', ['activation_key' => $m[0], 'login' => 'M-0001', 'password' => 'correct-horse-42', 'serial' => 'Z108-1'])->assertCreated();
        $t = Terminal::first();
        $this->actingAs($this->owner, 'merchant')->get('/merchant/terminals')->assertSee($t->device_no)->assertSee('使用済');

        $this->actingAs($this->owner, 'merchant')->put("/merchant/terminals/{$t->id}", ['location' => 'レジ1', 'receipt_name' => 'テスト店 2号店'])->assertRedirect();
        $this->assertSame(['レジ1', 'テスト店 2号店'], [$t->fresh()->location, $t->fresh()->receipt_name]);
        $this->assertSame(['location' => 'レジ1', 'receipt_name' => 'テスト店 2号店'], AuditLog::where('action', 'terminal.updated')->latest('id')->first()->after);
        $this->actingAs($this->owner, 'merchant')->get("/merchant/terminals/{$t->id}")->assertSee('レシートに印字する店舗名')->assertSee('テスト店 2号店');
        $this->actingAs($this->owner, 'merchant')->post("/merchant/terminals/{$t->id}/stop")->assertRedirect();
        $this->assertSame('stopped', $t->fresh()->status);
        $this->assertSame(0, TerminalToken::whereNull('revoked_at')->count());
    }

    public function test_other_merchants_terminal_is_not_found(): void
    {
        $t = Terminal::create(['serial' => 'Z', 'device_no' => 'T-00001', 'merchant_id' => $this->other()->id, 'status' => 'active']);
        $this->actingAs($this->owner, 'merchant')->get("/merchant/terminals/{$t->id}")->assertNotFound();
        $this->actingAs($this->owner, 'merchant')->post("/merchant/terminals/{$t->id}/stop")->assertNotFound();
    }

    public function test_known_exchange_addresses_warn_but_do_not_block_and_the_wallet_has_a_detail_page(): void
    {
        Mail::fake();
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $reviewer = AdminUser::create(['name' => 'r', 'email' => 'r@example.com', 'password' => 'correct-horse-42', 'role' => 'reviewer']);

        // No list yet: the check says so
        $this->startWallet('BTC', ['address' => self::BTC]);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/wallets/BTC/confirm')->assertOk()->assertSee('照合する一覧が未登録です');

        $this->actingAs($reviewer, 'admin')->get('/admin/exchange-addresses')->assertOk()->assertSee('一覧が未登録のため');
        $this->actingAs($reviewer, 'admin')->post('/admin/exchange-addresses', ['address' => self::BTC, 'exchange' => 'X'])->assertForbidden();
        $this->actingAs($admin, 'admin')->post('/admin/exchange-addresses/import', ['lines' => 'BTC,bad address,取引所A'])->assertSessionHasErrors('lines');
        $this->assertSame(0, ExchangeAddress::count());
        $this->actingAs($admin, 'admin')->post('/admin/exchange-addresses/import', ['lines' => "# comment\nBTC,".self::BTC.",取引所A,公開情報\n,0xAbCdEf0123456789aBcDeF0123456789AbCdEf01,取引所B"])->assertSessionHasNoErrors()->assertRedirect('/admin/exchange-addresses');
        $this->assertSame(2, ExchangeAddress::count());
        $this->assertNotNull(ExchangeAddress::match('JPYC', '0xabcdef0123456789abcdef0123456789abcdef01'));
        $this->assertNull(ExchangeAddress::match('XRP', self::BTC));

        // Listed: a warning, registration still goes through and the result is kept
        $code = $this->startWallet('BTC', ['address' => self::BTC]);
        $this->actingAs($this->owner, 'merchant')->get('/merchant/wallets/BTC/confirm')->assertOk()->assertSee('取引所のアドレスとして登録されています');
        $this->actingAs($this->owner, 'merchant')->post('/merchant/wallets/BTC', ['code' => $code, 'own_wallet' => 1, 'understood' => 1])->assertRedirect('/merchant/wallets');
        $w = MerchantWallet::activeFor($this->merchant->id, 'BTC');
        $this->assertSame(self::BTC, $w->address);
        $this->assertSame('w', collect($w->checks['items'])->firstWhere(0, '既知の取引所アドレス一覧')[1]);

        $staff = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 's', 'email' => 's@example.com', 'password' => 'correct-horse-42', 'role' => 'staff']);
        $this->actingAs($staff, 'merchant')->get('/merchant/wallets/BTC/detail')->assertOk()->assertSee(self::BTC)->assertSee('チェック結果（登録時）')->assertSee('要確認');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/wallets')->assertOk()->assertSee('/merchant/wallets/BTC/detail');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/wallets/DOGE/detail')->assertNotFound();

        $this->actingAs($reviewer, 'admin')->get('/admin/exchange-addresses')->assertOk()->assertSee('M-0001')->assertSee('取引所A');
        $this->actingAs($reviewer, 'admin')->get("/admin/merchants/{$this->merchant->id}")->assertOk()->assertSee('取引所アドレス一覧に該当（取引所A）');
        $e = ExchangeAddress::where('exchange', '取引所A')->first();
        $this->actingAs($admin, 'admin')->delete("/admin/exchange-addresses/{$e->id}")->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'exchange_address.deleted']);
    }
}
