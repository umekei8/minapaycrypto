<?php

namespace Tests\Feature\Payments;

use App\Http\Presenters\PaymentPresenter;
use App\Models\AdminUser;
use App\Models\Currency;
use App\Models\MerchantUser;
use App\Services\Chain\TronWatcher;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentService;
use App\Services\Wallets\AddressValidator;
use App\Support\PaymentView;
use Brick\Math\BigDecimal;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** USDT (Tether, TRC-20 on TRON): for merchants outside Japan, allowed merchant by merchant by the operator. */
class UsdtTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private ?MerchantUser $owner = null;

    private const CONTRACT = 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t';

    // Valid TRON addresses (base58check, 0x41 prefix).
    private const WALLET = 'TLa2f6VPqDgRE67v1736s7bJ8Ray5wYjU7';

    private const SENDER = 'TQn9Y2khEsLJW1ChVWFMSMeRDow5KcbLSE';

    private function owner(): MerchantUser
    {
        return MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42', 'role' => 'owner']);
    }

    private function allowUsdt(): void
    {
        $this->setUpMerchant();
        $this->merchant->update(['allowed_currencies' => ['USDT'], 'enabled_currencies' => [...$this->merchant->enabled_currencies, 'USDT']]);
        $this->merchant->wallets()->create(['currency' => 'USDT', 'address' => self::WALLET]);
        $this->rate('USDT', '157.40');
    }

    public function test_seeded_restricted_and_kept_off_public_pages(): void
    {
        $this->setUpMerchant();
        $usdt = Currency::where('code', 'USDT')->firstOrFail();
        $this->assertTrue($usdt->enabled);
        $this->assertTrue($usdt->restricted);
        $this->assertSame(['tron', 4, self::CONTRACT], [$usdt->network, $usdt->decimals, $usdt->contract_address]);
        $this->assertContains('USDT', PaymentView::coins());           // admin lists
        $this->assertNotContains('USDT', PaymentView::publicCoins());  // API docs
        $this->get('/docs/api')->assertOk()->assertDontSee('USDT');
        $this->get('/docs/api/openapi.json')->assertOk()->assertDontSee('USDT');
        // Re-seeding keeps it restricted.
        $this->seed(MasterSeeder::class);
        $this->assertTrue(Currency::where('code', 'USDT')->value('restricted'));
    }

    public function test_not_allowed_merchants_cannot_choose_or_pay_in_usdt(): void
    {
        $this->setUpMerchant();
        $this->assertNotContains('USDT', Currency::offeredTo($this->merchant)->pluck('code')->all());
        $this->actingAs($this->owner ??= $this->owner(), 'merchant')->get('/merchant/settings')->assertOk()->assertDontSee('value="USDT"', false);
        $this->actingAs($this->owner ??= $this->owner(), 'merchant')->put('/merchant/settings', [
            'payment_mode' => 'normal', 'fee_payer' => 'merchant', 'enabled_currencies' => ['BTC', 'USDT'],
        ])->assertSessionHasErrors('enabled_currencies.1');

        // Even written into the merchant's list directly, a payment is refused.
        $this->merchant->update(['enabled_currencies' => [...$this->merchant->enabled_currencies, 'USDT']]);
        $this->merchant->wallets()->create(['currency' => 'USDT', 'address' => self::WALLET]);
        $this->rate('USDT', '157.40');
        $this->expectException(PaymentException::class);
        $this->pay(['amount_jpy' => 2000, 'currency' => 'USDT']);
    }

    public function test_allowed_merchants_choose_it_in_their_settings(): void
    {
        $this->setUpMerchant();
        $this->merchant->update(['allowed_currencies' => ['USDT']]);
        $this->actingAs($this->owner ??= $this->owner(), 'merchant')->get('/merchant/settings')->assertOk()->assertSee('value="USDT"', false);
        $this->actingAs($this->owner ??= $this->owner(), 'merchant')->put('/merchant/settings', [
            'payment_mode' => 'normal', 'fee_payer' => 'merchant', 'enabled_currencies' => ['USDT'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['USDT'], $this->merchant->fresh()->enabled_currencies);
    }

    public function test_new_merchants_never_get_usdt_by_default(): void
    {
        $this->assertNotContains('USDT', Currency::where('enabled', true)->where('restricted', false)->pluck('code')->all());
    }

    public function test_payment_amount_qr_and_explorer(): void
    {
        $this->allowUsdt();
        $p = $this->pay(['amount_jpy' => 2000, 'currency' => 'USDT']);
        $this->assertSame(['awaiting_payment', 'tron', self::WALLET], [$p->status, $p->network, $p->pay_to_address]);
        $base = PaymentService::estimate($p->total_jpy, '157.40', 4);
        $tail = BigDecimal::of($p->crypto_amount)->minus($base)->multipliedBy(10000)->toInt();
        $this->assertTrue($tail >= 1 && $tail <= 99, "tail {$tail}");
        $this->assertSame(self::WALLET, PaymentPresenter::uri($p, 4));
        $this->assertSame('https://tronscan.org/#/transaction/ab', PaymentView::explorer('USDT', 'ab'));

        $p2 = app(PaymentService::class)->create($this->merchant, ['amount_jpy' => 2000, 'currency' => 'USDT'], 'api');
        $this->get(route('pay.show', $p2))->assertOk()->assertSee('img/coins/usdt.png', false)
            ->assertSee('USDT は必ず TRON（TRC-20）ネットワークで送ってください。');
    }

    public function test_addresses(): void
    {
        $v = app(AddressValidator::class);
        $this->assertNull($v->error('USDT', self::WALLET));
        $this->assertNull($v->error('USDT', self::SENDER));
        $this->assertNotNull($v->error('USDT', substr(self::WALLET, 0, -1).'8'));   // checksum
        $this->assertNotNull($v->error('USDT', '0x00000000000000000000000000000000000000aa'));
        $this->assertNotNull($v->error('USDT', 'rHb9CJAWyB4rj91VRWn96DkukG4bwdtyTh'));
    }

    public function test_watcher_reads_solidified_and_pending_transfers(): void
    {
        $this->allowUsdt();
        $p = $this->pay(['amount_jpy' => 2000, 'currency' => 'USDT']);
        $raw = (string) BigDecimal::of($p->crypto_amount)->withPointMovedRight(6)->toScale(0);
        $t = fn ($id, $value, $to = self::WALLET, $contract = self::CONTRACT) => ['transaction_id' => $id, 'from' => self::SENDER, 'to' => $to,
            'type' => 'Transfer', 'value' => $value, 'block_timestamp' => now()->getTimestampMs(),
            'token_info' => ['address' => $contract, 'decimals' => 6, 'symbol' => 'USDT']];
        Http::fake(function ($request) use ($t, $raw) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $q);
            $this->assertSame(['true', self::CONTRACT], [$q['only_to'], $q['contract_address']]);

            return Http::response(['success' => true, 'data' => isset($q['only_confirmed'])
                ? [$t('aa', $raw), $t('bb', '5', 'TQn9Y2khEsLJW1ChVWFMSMeRDow5KcbLSE'), $t('cc', '7', self::WALLET, 'TXLAQ63Xg1NAzckPwKHvzw7CSEmLMEqcdj')]
                : [$t('aa', $raw), $t('dd', '1000000')]]);
        });
        $seen = app(TronWatcher::class)->incoming($p);
        $this->assertSame(['aa' => [1, BigDecimal::of($p->crypto_amount)->toScale(6)->__toString()], 'dd' => [0, '1.000000']],
            collect($seen)->mapWithKeys(fn ($o) => [$o->txHash => [$o->confirmations, (string) BigDecimal::of($o->amount)->toScale(6)]])->all());
    }

    public function test_admin_allows_and_takes_back_usdt_merchant_by_merchant(): void
    {
        $this->setUpMerchant();
        $admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->actingAs($admin, 'admin')->get("/admin/merchants/{$this->merchant->id}/edit")->assertOk()
            ->assertSee('name="allowed_currencies[]" value="USDT"', false)->assertDontSee('name="enabled_currencies[]" value="USDT"', false);
        $form = fn (array $extra) => $this->merchant->fresh()->only(['business_type', 'company', 'store_name', 'industry', 'usage', 'representative',
            'email', 'phone', 'payment_mode', 'fee_payer']) + ['address' => '東京都千代田区1-1', 'store_name' => 'テスト店', 'enabled_currencies' => ['BTC', 'ETH']] + $extra;
        $put = fn (array $extra) => $this->actingAs($admin, 'admin')->put("/admin/merchants/{$this->merchant->id}", $form($extra))->assertSessionHasNoErrors();

        // Allowing turns it on.
        $put(['allowed_currencies' => ['USDT']]);
        $m = $this->merchant->fresh();
        $this->assertSame([['BTC', 'ETH', 'USDT'], ['USDT']], [$m->enabled_currencies, $m->allowed_currencies]);

        // The merchant turns it off in its settings; saving the admin form keeps that choice.
        $m->update(['enabled_currencies' => ['BTC', 'ETH']]);
        $put(['allowed_currencies' => ['USDT']]);
        $this->assertSame(['BTC', 'ETH'], $this->merchant->fresh()->enabled_currencies);

        // Taking the permission away turns it off.
        $this->merchant->update(['enabled_currencies' => ['BTC', 'ETH', 'USDT']]);
        $put([]);
        $m = $this->merchant->fresh();
        $this->assertSame([['BTC', 'ETH'], null], [$m->enabled_currencies, $m->allowed_currencies]);
    }
}
