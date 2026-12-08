<?php

namespace Tests\Feature\Api;

use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\WebhookEvent;
use App\Services\Payments\RefundVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

class RefundVerificationTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private MerchantUser $owner;

    private const BTC = 'bc1qar0srrr7xfkvy5l643lydnw9re59gtzzwf5mdq';

    private const XRP = 'rPT1Sjq2YGrBMTttX4GZHjKu9dyfzbpAYe';

    private const SOL = 'So11111111111111111111111111111111111111112';

    private const ETH = '0x52908400098527886E0F7030069857D2E4169EE7';

    private const TXID = '4be1d07c4be1d07c4be1d07c4be1d07c4be1d07c4be1d07c4be1d07c4be1d07c';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
        Mail::fake();
    }

    private function api(string $key): static
    {
        return $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json']);
    }

    private function verifier(): RefundVerifier
    {
        return app(RefundVerifier::class);
    }

    /** A live crypto refund record on a confirmed BTC payment. */
    private function liveRefund(string $currency, string $amount, ?string $to, ?string $hash): Refund
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $p->moveTo('confirmed', 'test', ['received_amount' => $p->crypto_amount, 'confirmed_at' => now()]);

        return Refund::create(['public_id' => Refund::nextId(), 'payment_id' => $p->id, 'merchant_id' => $this->merchant->id, 'created_by' => $this->owner->id,
            'scope' => 'partial', 'amount_jpy' => 1000, 'reason' => 'customer', 'method' => $currency === 'BTC' ? 'crypto_same' : 'crypto_other',
            'currency' => $currency, 'crypto_amount' => $amount, 'to_address' => $to, 'tx_hash' => $hash, 'status' => 'done', 'refunded_at' => now()])->refresh();
    }

    private function fake(array $stubs): void
    {
        Http::swap(new Factory);
        Http::fake($stubs);
    }

    private function types(): array
    {
        return WebhookEvent::where('type', 'like', 'refund.verif%')->orderBy('id')->pluck('type')->all();
    }

    public function test_test_mode_hashes_choose_the_result(): void
    {
        $key = ApiKey::issue($this->merchant, null, false)[1];
        $id = $this->api($key)->postJson('/api/v1/payments', ['amount_jpy' => 5000, 'currency' => 'BTC'])->json('id');
        $this->api($key)->postJson("/api/v1/test/payments/{$id}/confirm")->assertOk();

        $this->api($key)->postJson("/api/v1/payments/{$id}/refunds", ['amount_jpy' => 1000, 'method' => 'crypto',
            'crypto' => ['currency' => 'BTC', 'amount' => '0.0001', 'to_address' => self::BTC, 'tx_hash' => 'test_ok_1']])
            ->assertCreated()->assertJsonPath('chain_verification', ['status' => 'pending', 'checked_at' => null]);
        $this->api($key)->postJson("/api/v1/payments/{$id}/refunds", ['amount_jpy' => 1000, 'method' => 'crypto',
            'crypto' => ['currency' => 'BTC', 'amount' => '0.0001', 'to_address' => self::BTC, 'tx_hash' => 'test_ng_1']])->assertCreated();
        $this->api($key)->postJson("/api/v1/payments/{$id}/refunds", ['amount_jpy' => 1000, 'method' => 'cash'])
            ->assertCreated()->assertJsonPath('chain_verification', null);

        $this->assertSame(2, $this->verifier()->runDue());
        $this->api($key)->getJson('/api/v1/refunds/RF-0001')->assertJsonPath('chain_verification.status', 'matched')
            ->assertJsonPath('chain_verification.checked_at', '2026-12-10T12:00:00+09:00');
        $this->api($key)->getJson('/api/v1/refunds/RF-0002')->assertJsonPath('chain_verification.status', 'mismatch');
        $this->assertSame(['refund.verified', 'refund.verification_failed'], $this->types());
        $this->assertSame(0, $this->verifier()->runDue());

        // Live keys cannot use the test prefixes.
        $live = ApiKey::issue($this->merchant, null)[1];
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $p->moveTo('confirmed', 'test', ['received_amount' => $p->crypto_amount, 'confirmed_at' => now()]);
        $this->api($live)->postJson("/api/v1/payments/{$p->public_id}/refunds", ['amount_jpy' => 1000, 'method' => 'crypto',
            'crypto' => ['currency' => 'BTC', 'amount' => '0.0001', 'tx_hash' => 'test_ok_1']])->assertStatus(400)->assertJsonPath('error.param', 'crypto.tx_hash');
    }

    public function test_bitcoin_match_mismatch_retry_and_not_found(): void
    {
        $tx = fn (int $sats, bool $confirmed = true) => Http::response(['txid' => self::TXID, 'status' => ['confirmed' => $confirmed],
            'vout' => [['scriptpubkey_address' => self::BTC, 'value' => $sats], ['scriptpubkey_address' => 'bc1qchange', 'value' => 99999]]]);
        $this->fake(['mempool.space/api/tx/*' => $tx(13000)]);
        $r = $this->liveRefund('BTC', '0.00013', self::BTC, self::TXID);
        $this->assertSame('pending', $r->chain_status);
        $this->verifier()->runDue();
        $r->refresh();
        $this->assertSame(['matched', null], [$r->chain_status, $r->chain_issues]);
        $this->assertSame(['system', ['chain_status' => 'matched']], [AuditLog::where('action', 'refund.verified')->value('actor_type'), AuditLog::where('action', 'refund.verified')->first()->after]);

        // Editing the amount re-checks it: now it differs.
        $r->refresh()->update(['crypto_amount' => '0.00014']);
        $this->assertSame('pending', $r->chain_status);
        $this->verifier()->runDue();
        $this->assertSame(['mismatch', ['amount']], [$r->fresh()->chain_status, $r->fresh()->chain_issues]);
        $r->refresh()->update(['to_address' => 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4']);
        $this->verifier()->runDue();
        $this->assertSame(['to_address'], $r->fresh()->chain_issues);

        // Waiting for a block: stays pending.
        $this->fake(['mempool.space/api/tx/*' => $tx(13000, false)]);
        $r->refresh()->update(['to_address' => self::BTC, 'crypto_amount' => '0.00013']);
        $this->verifier()->runDue();
        $this->assertSame(['pending', now()->addMinutes(10)->toDateTimeString()], [$r->fresh()->chain_status, $r->fresh()->chain_next_check_at->toDateTimeString()]);

        // Unknown hash: retried with growing gaps, then not_found after a day.
        $this->fake(['mempool.space/api/tx/*' => Http::response('Transaction not found', 404)]);
        $r->refresh()->update(['tx_hash' => strrev(self::TXID)]);
        $this->verifier()->runDue();
        $r->refresh();
        $this->assertSame(['pending', 1, now()->addMinute()->toDateTimeString()], [$r->chain_status, $r->chain_attempts, $r->chain_next_check_at->toDateTimeString()]);
        $this->travel(2)->minutes();
        $this->verifier()->runDue();
        $this->assertSame(2, $r->fresh()->chain_attempts);
        $this->travel(25)->hours();
        $this->verifier()->runDue();
        $this->assertSame('not_found', $r->fresh()->chain_status);

        // Provider down: no deadline, back in 10 minutes.
        $this->fake(['mempool.space/*' => Http::response('', 503)]);
        $r->refresh()->update(['tx_hash' => self::TXID]);
        $this->verifier()->runDue();
        $this->assertSame(['pending', 0], [$r->fresh()->chain_status, $r->fresh()->chain_attempts]);

        // Canceling stops the check; status-only edits keep a result.
        $r->refresh()->update(['status' => 'canceled', 'cancel_reason' => 'x']);
        $this->assertNull($r->fresh()->chain_status);
        $this->assertSame(['refund.verified', 'refund.verification_failed', 'refund.verification_failed', 'refund.verification_failed'], $this->types());
    }

    public function test_xrpl_solana_and_ethereum_lookups(): void
    {
        $xrpHash = strtoupper(self::TXID);
        $this->fake(['xrplcluster.com' => Http::response(['result' => ['status' => 'success', 'validated' => true, 'hash' => $xrpHash,
            'TransactionType' => 'Payment', 'Destination' => self::XRP, 'meta' => ['TransactionResult' => 'tesSUCCESS', 'delivered_amount' => '12500000']]])]);
        $x = $this->liveRefund('XRP', '12.5', self::XRP, $xrpHash);
        $this->verifier()->check($x);
        $this->assertSame('matched', $x->fresh()->chain_status);

        $this->fake(['xrplcluster.com' => Http::response(['result' => ['status' => 'success', 'validated' => true,
            'tx_json' => ['TransactionType' => 'Payment', 'Destination' => self::XRP], 'meta' => ['TransactionResult' => 'tecPATH_DRY']]])]);
        $x->refresh()->update(['tx_hash' => strrev($xrpHash)]);
        $this->verifier()->check($x->fresh());
        $this->assertSame(['mismatch', ['failed']], [$x->fresh()->chain_status, $x->fresh()->chain_issues]);

        $sig = '5VERv8NMvzbJMEkV8xnrLkEaWRtSz9CosKDYjCJjBRnbJLgp8uirBgmQpjKhoR4tjF3ZpRzrFmBV6UjKdiSZkQUW';
        $this->fake(['api.mainnet-beta.solana.com' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => [
            'slot' => 1, 'meta' => ['err' => null, 'preBalances' => [5000000000, 0], 'postBalances' => [3499995000, 1500000000]],
            'transaction' => ['message' => ['accountKeys' => [['pubkey' => 'Sender1111111111111111111111111111111111111'], ['pubkey' => self::SOL]]]],
        ]])]);
        $s = $this->liveRefund('SOL', '1.5', self::SOL, $sig);
        $this->verifier()->check($s);
        $this->assertSame('matched', $s->fresh()->chain_status);

        // Ethereum without a key: waits (no deadline).
        config(['chains.ethereum.url' => null]);
        $hash = '0x'.self::TXID;
        $e = $this->liveRefund('JPYC', '3000', self::ETH, $hash);
        $this->verifier()->check($e);
        $this->assertSame(['pending', 0], [$e->fresh()->chain_status, $e->fresh()->chain_attempts]);

        // JPYC: the Transfer log of the token contract, in the token's own decimals.
        config(['chains.ethereum.url' => 'https://eth.example.test/v2/x']);
        $to = '0x000000000000000000000000'.strtolower(substr(self::ETH, 2));
        $this->fake(['eth.example.test/*' => function (HttpRequest $req) use ($to) {
            return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => match ($req['method']) {
                'eth_getTransactionByHash' => ['blockNumber' => '0x10', 'to' => '0xE7C3D8C9a439feDe00D2600032D5dB0Be71C3c29', 'value' => '0x0'],
                'eth_getTransactionReceipt' => ['status' => '0x1', 'logs' => [[
                    'address' => '0xe7c3d8c9a439fede00d2600032d5db0be71c3c29',
                    'topics' => ['0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef', '0x'.str_repeat('0', 64), $to],
                    'data' => '0x'.str_pad(dechex(250050), 64, '0', STR_PAD_LEFT),   // 2500.50 with 2 decimals
                ]]],
                'eth_call' => '0x'.str_pad(dechex(2), 64, '0', STR_PAD_LEFT),
            }]);
        }]);
        $this->verifier()->check($e->fresh());
        $this->assertSame(['mismatch', ['amount']], [$e->fresh()->chain_status, $e->fresh()->chain_issues]);
        $e->refresh()->update(['crypto_amount' => '2500.5']);
        $this->verifier()->check($e->fresh());
        $this->assertSame('matched', $e->fresh()->chain_status);

        // Portal shows the result and the history line.
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds/'.$e->public_id)->assertOk()->assertSee('チェーン照合')->assertSee('一致')->assertSee('システム');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds/'.$x->public_id)->assertOk()->assertSee('トランザクションが失敗しています');
        $this->actingAs($this->owner, 'merchant')->get('/merchant/refunds')->assertOk()->assertSee('照合不一致');
        $this->assertSame(0, Payment::anyMode()->where('livemode', false)->count());
    }
}
