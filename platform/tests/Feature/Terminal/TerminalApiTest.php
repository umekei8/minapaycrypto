<?php

namespace Tests\Feature\Terminal;

use App\Models\AuditLog;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Terminal;
use App\Models\TerminalActivationKey;
use App\Models\WebhookEvent;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class TerminalApiTest extends TestCase
{
    use PaymentFixtures;
    use RefreshDatabase;

    private const API = '/api/terminal/v1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMerchant();
        MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '店主', 'email' => 'owner@shop.example', 'password' => 'correct-horse-42']);
    }

    private function activate(array $over = []): TestResponse
    {
        return $this->postJson(self::API.'/activate', $over + [
            'activation_key' => TerminalActivationKey::issue($this->merchant), 'login' => 'M-0001',
            'password' => 'correct-horse-42', 'serial' => 'Z108-0001', 'app_version' => '2.0.0',
        ]);
    }

    private function token(): string
    {
        return $this->activate()->assertCreated()->json('token');
    }

    public function test_activation_issues_a_token_and_the_config(): void
    {
        $res = $this->activate()->assertCreated();
        $this->assertStringStartsWith('tt_', $res->json('token'));
        $res->assertJsonPath('config.terminal.device_no', 'T-00001')
            ->assertJsonPath('config.merchant.store_name', 'テスト店')
            ->assertJsonPath('config.terminal.receipt_name', 'テスト店')
            ->assertJsonPath('config.currencies.0.code', 'BTC')
            ->assertJsonPath('config.currencies.0.wallet.address', 'bc1qtest');
        $this->assertSame('active', Terminal::first()->status);
        // The key is single-use.
        $this->postJson(self::API.'/activate', ['activation_key' => 'ACT-XXXX-XXXX', 'login' => 'M-0001', 'password' => 'correct-horse-42', 'serial' => 'Z108-0001'])
            ->assertStatus(422)->assertJsonPath('error.code', 'activation_failed');
    }

    public function test_activation_refusals_share_one_message(): void
    {
        foreach ([['password' => 'wrong-password-1'], ['login' => 'M-9999'], ['activation_key' => 'ACT-AAAA-BBBB']] as $bad) {
            $this->activate($bad)->assertStatus(422)->assertJsonPath('error.code', 'activation_failed');
        }
        $key = TerminalActivationKey::issue($this->merchant);
        $this->travel(25)->hours();
        $this->activate(['activation_key' => $key])->assertStatus(422);
    }

    public function test_failed_activations_are_recorded_for_the_merchant_without_secrets(): void
    {
        $used = TerminalActivationKey::issue($this->merchant);
        $this->activate(['activation_key' => $used])->assertCreated();
        $this->activate(['activation_key' => $used, 'serial' => 'ANDROID-1'])->assertStatus(422);
        $this->activate(['password' => 'wrong-password-1'])->assertStatus(422);
        $this->activate(['activation_key' => 'ACT-AAAA-BBBB'])->assertStatus(422);
        $logs = AuditLog::where('action', 'terminal.activation_failed')->orderBy('id')->get();
        $this->assertSame(['key_used', 'bad_login', 'key_unknown'], $logs->map(fn ($l) => $l->after['why'])->all());
        $this->assertSame([$this->merchant->id], $logs->pluck('subject_id')->unique()->values()->all());
        $this->assertSame('ANDROID-1', $logs[0]->after['serial']);
        $this->assertStringNotContainsString('correct-horse', $logs->toJson());
        $this->assertStringNotContainsString('wrong-password', $logs->toJson());

        $owner = MerchantUser::first();
        $owner->update(['role' => 'owner']);
        $this->actingAs($owner, 'merchant')->get('/merchant/terminals')->assertOk()
            ->assertSee('アクティベートできなかった記録')->assertSee('キーは使用済みです')->assertSee('ANDROID-1');
    }

    public function test_reactivation_revokes_the_old_token(): void
    {
        $old = $this->token();
        $new = $this->token();
        $this->getJson(self::API.'/config', ['Authorization' => "Bearer {$old}"])->assertStatus(401);
        $this->getJson(self::API.'/config', ['Authorization' => "Bearer {$new}"])->assertOk();
        $this->assertSame(1, Terminal::count());
    }

    public function test_payment_flow_create_poll_list_cancel(): void
    {
        $h = ['Authorization' => 'Bearer '.$this->token()];
        $res = $this->postJson(self::API.'/payments', ['amount_jpy' => 3000, 'currency' => 'XRP'], $h)->assertCreated()
            ->assertJsonPath('status', 'awaiting_payment')->assertJsonPath('currency', 'XRP')
            ->assertJsonPath('pay_to.address', 'rXRPaddr');
        $id = $res->json('id');
        $tag = $res->json('pay_to.destination_tag');
        $this->assertSame('rXRPaddr', $res->json('payment_uri'));
        $this->assertTrue(BigDecimal::of($res->json('crypto_amount'))->isGreaterThan(10));   // 3000 / 300, plus the tail

        Http::fake(['xrplcluster.com' => Http::response(['result' => ['status' => 'success', 'transactions' => []]])]);
        $this->getJson(self::API."/payments/{$id}", $h)->assertOk()->assertJsonPath('status', 'awaiting_payment');
        Http::assertSentCount(1);
        $this->getJson(self::API."/payments/{$id}", $h)->assertOk();
        Http::assertSentCount(1);   // throttled: at most one chain check per 5 s

        $this->getJson(self::API.'/payments', $h)->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('has_more', false);
        $this->postJson(self::API."/payments/{$id}/cancel", [], $h)->assertOk()->assertJsonPath('status', 'canceled');
        $this->postJson(self::API."/payments/{$id}/cancel", [], $h)->assertStatus(409)->assertJsonPath('error.code', 'invalid_state')
            ->assertJsonPath('error.message', 'この決済はすでに取り消されています。');
    }

    public function test_quote_previews_fee_total_and_estimated_amounts(): void
    {
        Setting::updateOrCreate(['key' => 'rate_markup_percent'], ['value' => '1']);
        $h = ['Authorization' => 'Bearer '.$this->token()];
        // Merchant pays the fee: total = amount; 3,030 / (300 / 1.01) = 10.201 XRP (rounded up).
        $this->getJson(self::API.'/quote?amount_jpy=3030', $h)->assertOk()
            ->assertJsonPath('platform_fee.amount_jpy', 0)->assertJsonPath('total_jpy', 3030)
            ->assertJsonPath('currencies.XRP.crypto_amount', '10.2010')
            ->assertJsonPath('currencies.XRP.rate_jpy', '297.03')
            ->assertJsonPath('currencies.JPYC.crypto_amount', '3060.31');
        // The payment itself adds a tail of 1-99 units of 0.0001 XRP to the same base amount (and a tag).
        $p = $this->postJson(self::API.'/payments', ['amount_jpy' => 3030, 'currency' => 'XRP'], $h)->json();
        $tail = BigDecimal::of($p['crypto_amount'])->minus('10.2010');
        $this->assertTrue($tail->isGreaterThanOrEqualTo('0.0001') && $tail->isLessThanOrEqualTo('0.0099'));

        $this->merchant->forceFill(['fee_payer' => 'customer'])->save();
        $q = $this->getJson(self::API.'/quote?amount_jpy=10000', $h)->assertOk()->json();
        $this->assertSame('customer', $q['platform_fee']['payer']);
        $this->assertSame(110, $q['platform_fee']['amount_jpy']);
        $this->assertSame(10110, $q['total_jpy']);
        $this->getJson(self::API.'/quote?amount_jpy=0', $h)->assertStatus(422);
        $this->getJson(self::API.'/quote?amount_jpy=1000')->assertStatus(401);
    }

    public function test_uris_for_each_currency(): void
    {
        $h = ['Authorization' => 'Bearer '.$this->token()];
        $btc = $this->postJson(self::API.'/payments', ['amount_jpy' => 5000, 'currency' => 'BTC'], $h)->json();
        // The URI drops trailing zeros (0.00033340 -> 0.0003334); the random tail can end in 0.
        $this->assertSame('bitcoin:bc1qtest?amount='.rtrim(rtrim($btc['crypto_amount'], '0'), '.'), $btc['payment_uri']);
        $sol = $this->postJson(self::API.'/payments', ['amount_jpy' => 2000, 'currency' => 'SOL'], $h)->json();
        $solAmount = rtrim(rtrim($sol['crypto_amount'], '0'), '.');   // 0.1 plus the tail
        $this->assertMatchesRegularExpression('/^0\.10\d{1,2}$/', $solAmount);
        $this->assertSame("solana:SoLaddr?amount={$solAmount}&reference={$sol['pay_to']['reference']}&label=MinaPay", $sol['payment_uri']);
        $jpyc = $this->postJson(self::API.'/payments', ['amount_jpy' => 2000, 'currency' => 'JPYC'], $h)->json();
        $this->assertStringStartsWith('ethereum:0xE7C3D8C9a439feDe00D2600032D5dB0Be71C3c29/transfer?address=0xabc&uint256=2000', $jpyc['payment_uri']);
        $this->assertMatchesRegularExpression('/^2000\.\d{2}$/', $jpyc['crypto_amount']);
    }

    public function test_errors_are_json_with_a_code(): void
    {
        $h = ['Authorization' => 'Bearer '.$this->token()];
        MerchantWallet::where('currency', 'ETH')->delete();
        $this->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'], $h)
            ->assertStatus(422)->assertJsonPath('error.code', 'wallet_not_registered');
        $this->getJson(self::API.'/payments/pay_nope', $h)->assertStatus(404)->assertJsonPath('error.code', 'not_found');
        $this->getJson(self::API.'/config')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');

        $this->merchant->update(['status' => 'suspended']);
        $this->getJson(self::API.'/config', $h)->assertStatus(403)->assertJsonPath('error.code', 'merchant_suspended');
    }

    public function test_terminals_only_see_their_own_payments(): void
    {
        $h = ['Authorization' => 'Bearer '.$this->token()];
        $mine = $this->postJson(self::API.'/payments', ['amount_jpy' => 1200, 'currency' => 'BTC'], $h)->assertCreated()->json('id');
        $other = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);   // created without a terminal
        $this->getJson(self::API."/payments/{$mine}", $h)->assertOk()->assertJsonPath('id', $mine);
        $this->getJson(self::API."/payments/{$other->public_id}", $h)->assertStatus(404);
        $this->postJson(self::API."/payments/{$other->public_id}/cancel", [], $h)->assertStatus(404);
        $list = $this->getJson(self::API.'/payments', $h)->assertOk()->json('data');
        $this->assertSame([$mine], array_column($list, 'id'));
        // a cursor taken from a payment of no terminal gives an empty page, not that payment's neighbours
        $this->assertSame([], $this->getJson(self::API.'/payments?starting_after='.$other->public_id, $h)->assertOk()->json('data'));
        $this->assertSame('awaiting_payment', $other->fresh()->status);
    }

    public function test_heartbeat_and_logout(): void
    {
        $h = ['Authorization' => 'Bearer '.$this->token()];
        $this->postJson(self::API.'/heartbeat', ['app_version' => '2.0.1', 'status' => ['printer' => 'ok']], $h)->assertOk();
        $t = Terminal::first();
        $this->assertSame(['2.0.1', ['printer' => 'ok']], [$t->app_version, $t->last_status]);
        $this->postJson(self::API.'/logout', [], $h)->assertOk();
        $this->getJson(self::API.'/config', $h)->assertStatus(401);
    }

    public function test_a_refused_currency_leaves_no_half_made_payment(): void
    {
        $h = ['Authorization' => 'Bearer '.$this->token()];
        MerchantWallet::where('currency', 'ETH')->delete();
        $this->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'], $h)->assertStatus(422);
        $this->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => 'DOGE'], $h)
            ->assertStatus(422)->assertJsonPath('error.code', 'currency_not_available');
        $this->postJson(self::API.'/payments', ['amount_jpy' => 0, 'currency' => 'BTC'], $h)
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_amount');
        $this->postJson(self::API.'/payments', ['amount_jpy' => '1000.5', 'currency' => 'BTC'], $h)->assertStatus(422);
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, WebhookEvent::count());
        $this->getJson(self::API.'/payments', $h)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_list_cursor_must_be_one_of_the_terminals_payments(): void
    {
        $h = ['Authorization' => 'Bearer '.$this->token()];
        $mine = $this->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => 'BTC'], $h)->json('id');
        $other = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);   // a later payment, not from this terminal
        $this->getJson(self::API.'/payments?starting_after='.$other->public_id, $h)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::API.'/payments?starting_after='.$mine, $h)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::API.'/payments', $h)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine);
    }

    public function test_a_key_used_by_a_concurrent_activation_is_refused(): void
    {
        $key = TerminalActivationKey::issue($this->merchant);
        // Another activation uses the key between this request's lookup and its claim.
        TerminalActivationKey::retrieved(function (TerminalActivationKey $k) {
            TerminalActivationKey::whereKey($k->id)->update(['used_at' => now()]);
        });
        $this->activate(['activation_key' => $key])->assertStatus(422)->assertJsonPath('error.code', 'activation_failed');
        $this->assertSame(0, Terminal::count());
        $this->assertSame('key_used', AuditLog::where('action', 'terminal.activation_failed')->first()->after['why']);
    }

    public function test_the_customer_display_language_is_kept_with_the_payment(): void
    {
        $h = ['Authorization' => 'Bearer '.$this->token()];
        $en = $this->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => 'XRP', 'locale' => 'en'], $h)->assertCreated()->json('id');
        $old = $this->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => 'XRP'], $h)->assertCreated()->json('id');
        $this->postJson(self::API.'/payments', ['amount_jpy' => 1000, 'currency' => 'XRP', 'locale' => 'fr'], $h)->assertUnprocessable();
        $this->assertSame('en', Payment::where('public_id', $en)->value('locale'));
        $this->assertSame('ja', Payment::where('public_id', $old)->value('locale'));
    }
}
