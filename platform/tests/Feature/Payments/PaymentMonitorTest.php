<?php

namespace Tests\Feature\Payments;

use App\Mail\PaymentNoticeMail;
use App\Models\Currency;
use App\Models\Payment;
use App\Services\Payments\PaymentMonitor;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PaymentMonitorTest extends TestCase
{
    use PaymentFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMerchant();
    }

    private function check(Payment $p): Payment
    {
        return app(PaymentMonitor::class)->check($p->fresh(), 'test');
    }

    private function units(string $amount, int $decimals): string
    {
        return (string) BigDecimal::of($amount)->withPointMovedRight($decimals)->toScale(0);
    }

    /** mempool.space /address/{a}/txs entry paying $sats to the merchant (plus change elsewhere). */
    private function btcTx(string $txid, int $sats, ?int $height = null, ?int $time = null): array
    {
        return [
            'txid' => $txid,
            'vin' => [['prevout' => ['scriptpubkey_address' => 'bc1qcustomer', 'value' => $sats + 50000]]],
            'vout' => [['scriptpubkey_address' => 'bc1qtest', 'value' => $sats], ['scriptpubkey_address' => 'bc1qchange', 'value' => 40000]],
            'status' => $height ? ['confirmed' => true, 'block_height' => $height, 'block_time' => $time ?? now()->timestamp] : ['confirmed' => false],
        ];
    }

    /** What the fake chain APIs answer; tests change these between checks. */
    private mixed $btcTxs = [];

    private ?\Closure $alchemy = null;

    private bool $faked = false;

    private int $lookup = 404;

    private const TX1 = 'a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1';

    private const TXA = 'b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2';

    private const TXB = 'c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3';

    private function fakeBtc(array|int $txs): void
    {
        $this->btcTxs = $txs;
        $this->fakeAll();
    }

    private function fakeAll(): void
    {
        if ($this->faked) {
            return;
        }
        $this->faked = true;
        Http::fake([
            'mempool.space/api/blocks/tip/height' => fn () => Http::response('900000'),
            'mempool.space/api/address/*' => fn () => is_int($this->btcTxs) ? Http::response('', $this->btcTxs) : Http::response($this->btcTxs),
            'eth-mainnet.g.alchemy.com/*' => fn ($req) => ($this->alchemy)($req),
        ]);
    }

    public function test_btc_detected_then_confirmed(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $sats = (int) $this->units($p->crypto_amount, 8);

        $this->fakeBtc([$this->btcTx('tx1', $sats)]);
        $p = $this->check($p);
        $this->assertSame(['detected', 0], [$p->status, $p->current_confirmations]);
        $this->assertNotNull($p->detected_at);

        $this->fakeBtc([$this->btcTx('tx1', $sats, 900000)]);
        $p = $this->check($p);
        $this->assertSame(['confirmed', 1], [$p->status, $p->current_confirmations]);
        $this->assertSame(BigDecimal::of($p->crypto_amount)->toScale(8)->__toString(), (string) BigDecimal::of($p->received_amount)->toScale(8));
        $this->assertSame(['requires_currency', 'awaiting_payment', 'detected', 'confirmed'], $p->statusLogs()->orderBy('id')->pluck('to')->all());
        $this->assertSame('bc1qcustomer', $p->transactions()->first()->from_address);
    }

    public function test_btc_transfer_that_vanishes_from_the_chain_fails_the_payment(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $sats = (int) $this->units($p->crypto_amount, 8);
        $this->lookup = 404;   // what mempool.space /tx/{id} answers
        $this->btcTxs = [$this->btcTx(self::TX1, $sats)];
        Http::fake([
            'mempool.space/api/blocks/tip/height' => fn () => Http::response('900000'),
            'mempool.space/api/address/*' => fn () => Http::response($this->btcTxs),
            'mempool.space/api/tx/*' => fn () => $this->lookup === 200 ? Http::response($this->btcTx(self::TX1, $sats)) : Http::response('Transaction not found', $this->lookup),
        ]);
        $this->assertSame('detected', $this->check($p)->status);

        // Gone from the address list (replaced or evicted): not given up at once.
        $this->btcTxs = [];
        $this->assertSame('detected', $this->check($p)->status);
        // Still in the node's mempool after the grace period: kept.
        $this->travel(PaymentMonitor::DROP_AFTER_MINUTES + 1)->minutes();
        $this->lookup = 200;
        $this->assertSame('detected', $this->check($p)->status);
        // A provider error changes nothing.
        $this->lookup = 503;
        $this->assertSame('detected', $this->check($p)->status);
        // Unknown to the chain after the grace period: the payment fails.
        $this->lookup = 404;
        $p = $this->check($p);
        $this->assertSame('failed', $p->status);
        $this->assertSame('0', rtrim(rtrim((string) $p->received_amount, '0'), '.') ?: '0');
        $this->assertSame('dropped', $p->transactions()->first()->status);
        $this->assertDatabaseHas('payment_alerts', ['payment_id' => $p->id, 'type' => 'tx_failed']);
        $this->assertDatabaseHas('events', ['type' => 'payment.failed']);
        // A failed payment is no longer watched.
        $this->assertSame('failed', $this->check($p)->status);
    }

    public function test_one_of_two_transfers_vanishing_leaves_the_payment_underpaid(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $sats = (int) $this->units($p->crypto_amount, 8);
        $half = intdiv($sats, 2);
        $this->btcTxs = [$this->btcTx(self::TXA, $half, 900000), $this->btcTx(self::TXB, $sats - $half)];
        Http::fake([
            'mempool.space/api/blocks/tip/height' => fn () => Http::response('900000'),
            'mempool.space/api/address/*' => fn () => Http::response($this->btcTxs),
            'mempool.space/api/tx/*' => fn () => Http::response('Transaction not found', 404),
        ]);
        $this->assertSame('detected', $this->check($p)->status);
        $this->btcTxs = [$this->btcTx(self::TXA, $half, 900000)];
        $this->travel(PaymentMonitor::DROP_AFTER_MINUTES + 1)->minutes();
        $p = $this->check($p);
        $this->assertSame('expired', $p->status);   // past its deadline with only half received
        $this->assertSame([self::TXA => 'confirmed', self::TXB => 'dropped'], $p->transactions()->pluck('status', 'tx_hash')->all());
        $this->assertSame((string) BigDecimal::of($half)->withPointMovedLeft(8)->toScale(8), (string) BigDecimal::of($p->received_amount)->toScale(8));
    }

    public function test_merchant_is_mailed_per_notification_level(): void
    {
        Mail::fake();
        $flow = function (): void {
            $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
            $sats = (int) $this->units($p->crypto_amount, 8);
            $this->btcTxs = [$this->btcTx('tx-'.$p->id, $sats)];
            $this->fakeAll();
            $this->check($p);
            $this->btcTxs = [$this->btcTx('tx-'.$p->id, $sats, 900000)];
            $this->check($p);
        };
        $sent = fn (string $kind) => Mail::sent(PaymentNoticeMail::class, fn ($m) => $m->kind === $kind)->count();

        $this->merchant->update(['notify_level' => 'all', 'notify_email' => 'notice@example.com']);
        $flow();
        $this->assertSame([1, 1], [$sent('detected'), $sent('confirmed')]);
        Mail::assertSent(PaymentNoticeMail::class, fn ($m) => $m->hasTo('notice@example.com') && ! str_contains($m->render(), 'bc1qtest'));

        $this->merchant->update(['notify_level' => 'confirmed', 'notify_email' => null]);
        $flow();
        $this->assertSame([1, 2], [$sent('detected'), $sent('confirmed')]);
        Mail::assertSent(PaymentNoticeMail::class, fn ($m) => $m->hasTo('shop@example.com'));

        $this->merchant->update(['notify_level' => 'alerts']);
        $flow();
        $this->assertSame([1, 2], [$sent('detected'), $sent('confirmed')]);
    }

    public function test_underpaid_then_expired_and_overpaid(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $sats = (int) $this->units($p->crypto_amount, 8);
        $this->fakeBtc([$this->btcTx('short', $sats - 1000, 900000)]);
        $this->assertSame('underpaid', $this->check($p)->status);
        $this->travel(16)->minutes();
        $this->assertSame('expired', $this->check($p)->status);

        $this->rate('BTC', '15000000');
        $q = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->fakeBtc([$this->btcTx('more', (int) $this->units($q->crypto_amount, 8) + 5000, 900000)]);
        $this->assertSame('overpaid', $this->check($q)->status);
    }

    public function test_an_underpaid_payment_is_topped_up_with_the_exact_shortfall_among_other_open_payments(): void
    {
        $a = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $sats = (int) $this->units($a->crypto_amount, 8);
        $this->fakeBtc([$this->btcTx('short', $sats - 1000, 900000)]);
        $this->assertSame('underpaid', $this->check($a)->status);   // the only open payment: the short transfer is A's

        $b = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);   // now two open payments on the address
        $this->fakeBtc([$this->btcTx('short', $sats - 1000, 900001), $this->btcTx('rest', 1000, 900002)]);
        $this->assertSame('confirmed', $this->check($a)->status);
        $this->assertSame(['rest', 'short'], $a->transactions()->orderBy('tx_hash')->pluck('tx_hash')->all());
        $this->assertSame('awaiting_payment', $this->check($b)->status);
    }

    public function test_awaiting_payment_expires_only_after_a_successful_check(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->travel(16)->minutes();
        $this->fakeBtc(503);
        $this->assertSame('awaiting_payment', $this->check($p)->status);   // source down: money may have arrived
        $this->fakeBtc([]);
        $this->assertSame('expired', $this->check($p)->status);
    }

    public function test_tail_matching_with_several_open_payments_on_one_address(): void
    {
        $a = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $b = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $bSats = (int) $this->units($b->crypto_amount, 8);
        // One exact transfer for B, one odd amount nobody can be sure about.
        $this->fakeBtc([$this->btcTx('forB', $bSats, 900000), $this->btcTx('odd', 12345, 900000)]);
        $this->assertSame('awaiting_payment', $this->check($a)->status);
        $this->assertSame('confirmed', $this->check($b)->status);
        $this->assertSame(['forB'], $b->transactions()->pluck('tx_hash')->all());

        // A transfer already counted for B is never counted again for another payment.
        $c = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $c->forceFill(['crypto_amount' => $b->crypto_amount])->save();
        $this->assertSame('awaiting_payment', $this->check($c)->status);
    }

    public function test_old_transfers_before_the_payment_are_ignored(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->fakeBtc([$this->btcTx('old', 777, 899000, now()->subHours(3)->timestamp)]);
        $this->assertSame('awaiting_payment', $this->check($p)->status);
    }

    public function test_xrp_uses_delivered_amount_tag_and_result(): void
    {
        $p = $this->pay(['amount_jpy' => 3000, 'currency' => 'XRP']);   // 10 XRP + tail? no: XRP uses a tag
        $drops = $this->units($p->crypto_amount, 6);
        $entry = fn (string $hash, string $delivered, int $tag, string $result = 'tesSUCCESS', bool $validated = true) => [
            'meta' => ['TransactionResult' => $result, 'delivered_amount' => $delivered],
            'tx' => ['TransactionType' => 'Payment', 'Account' => 'rCustomer', 'Destination' => 'rXRPaddr', 'DestinationTag' => $tag,
                'Amount' => $drops, 'hash' => $hash, 'ledger_index' => 90000000, 'date' => now()->timestamp - 946684800],
            'validated' => $validated,
        ];
        Http::fake(['xrplcluster.com' => Http::response(['result' => ['status' => 'success', 'transactions' => [
            $entry('wrongtag', $drops, $p->destination_tag + 1),
            $entry('failed', $drops, $p->destination_tag, 'tecUNFUNDED_PAYMENT'),
            $entry('partial', '1000000', $p->destination_tag),               // "Amount" says full, 1 XRP delivered
        ]]])]);
        $p = $this->check($p);
        $this->assertSame('underpaid', $p->status);
        $this->assertSame(['partial'], $p->transactions()->pluck('tx_hash')->all());
        $this->assertTrue(BigDecimal::of($p->received_amount)->isEqualTo(1));
    }

    public function test_xrp_sent_without_the_tag_is_matched_by_its_exact_amount(): void
    {
        $p = $this->pay(['amount_jpy' => 3000, 'currency' => 'XRP']);
        $other = $this->pay(['amount_jpy' => 3000, 'currency' => 'XRP']);
        $this->assertNotSame($p->crypto_amount, $other->crypto_amount);   // a unique tail as well as a unique tag
        $drops = $this->units($p->crypto_amount, 6);
        $entry = fn (string $hash, string $delivered, int $date) => [
            'meta' => ['TransactionResult' => 'tesSUCCESS', 'delivered_amount' => $delivered],
            'tx' => ['TransactionType' => 'Payment', 'Account' => 'rCustomer', 'Destination' => 'rXRPaddr',
                'Amount' => $delivered, 'hash' => $hash, 'ledger_index' => 90000000, 'date' => $date - 946684800],
            'validated' => true,
        ];
        Http::fake(['xrplcluster.com' => Http::response(['result' => ['status' => 'success', 'transactions' => [
            $entry('old', $drops, now()->subHours(3)->timestamp),                       // before the payment
            $entry('otheramount', $this->units($other->crypto_amount, 6), now()->timestamp),
            $entry('notag', $drops, now()->timestamp),
        ]]])]);
        $p = $this->check($p);
        $this->assertSame('confirmed', $p->status);
        $this->assertSame(['notag'], $p->transactions()->pluck('tx_hash')->all());
        $this->assertSame(['otheramount'], $this->check($other)->transactions()->pluck('tx_hash')->all());
    }

    public function test_xrp_falls_back_to_the_next_server(): void
    {
        $p = $this->pay(['amount_jpy' => 3000, 'currency' => 'XRP']);
        Http::fake([
            'xrplcluster.com' => Http::response('', 502),
            's1.ripple.com:51234' => Http::response(['result' => ['status' => 'success', 'transactions' => [[
                'meta' => ['TransactionResult' => 'tesSUCCESS', 'delivered_amount' => $this->units($p->crypto_amount, 6)],
                'tx_json' => ['TransactionType' => 'Payment', 'Account' => 'rC', 'Destination' => 'rXRPaddr', 'DestinationTag' => $p->destination_tag, 'ledger_index' => 1],
                'hash' => 'v2hash', 'validated' => true,
            ]]]]),
        ]);
        $this->assertSame('confirmed', $this->check($p)->status);
    }

    public function test_eth_and_jpyc_through_alchemy(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'ETH']);
        $this->assertSame('awaiting_payment', $this->check($p)->status);   // no API key: skipped, not expired

        config(['chains.ethereum.url' => 'https://eth-mainnet.g.alchemy.com/v2/k']);
        $wei = $this->units($p->crypto_amount, 18);
        $this->fakeAll();
        $this->alchemy = function ($req) use ($wei) {
            return match ($req['method']) {
                'alchemy_getAssetTransfers' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['transfers' => [[
                    'blockNum' => '0x1312d00', 'hash' => '0xethtx', 'from' => '0xcustomer', 'to' => '0xABC', 'value' => 0.1,
                    'rawContract' => ['value' => '0x'.BigInteger::of($wei)->toBase(16), 'address' => null, 'decimal' => '0x12'],
                    'metadata' => ['blockTimestamp' => now()->toIso8601ZuluString()],
                ]]]]),
                'eth_blockNumber' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0x1312d00']),
            };
        };
        $p = $this->check($p);
        $this->assertSame(['confirmed', 1], [$p->status, $p->current_confirmations]);   // address case differs: still matched

        Currency::where('code', 'JPYC')->update(['contract_address' => '0xjpyc']);
        $j = $this->pay(['amount_jpy' => 2000, 'currency' => 'JPYC']);
        $this->alchemy = function ($req) use ($j) {
            $this->assertSame(['erc20'], $req['params'][0]['category'] ?? ['erc20']);

            return $req['method'] === 'eth_blockNumber'
                ? Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0x10'])
                : Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['transfers' => [[
                    'blockNum' => '0xa', 'hash' => '0xjpyctx', 'from' => '0xc', 'to' => '0xabc',
                    'rawContract' => ['value' => '0x'.BigInteger::of($this->units($j->crypto_amount, 18))->toBase(16), 'decimal' => '0x12'],
                ]]]]);
        };
        $j = $this->check($j);
        $this->assertSame(['confirmed', 7], [$j->status, $j->current_confirmations]);
    }

    public function test_usdc_through_alchemy_in_6_decimals(): void
    {
        Currency::where('code', 'USDC')->update(['enabled' => true]);
        $this->merchant->update(['enabled_currencies' => [...$this->merchant->enabled_currencies, 'USDC']]);
        $this->merchant->wallets()->create(['currency' => 'USDC', 'address' => '0xabc']);
        $this->rate('USDC', '155');
        $u = $this->pay(['amount_jpy' => 2000, 'currency' => 'USDC']);
        config(['chains.ethereum.url' => 'https://eth-mainnet.g.alchemy.com/v2/k']);
        $this->fakeAll();
        $this->alchemy = function ($req) use ($u) {
            if ($req['method'] === 'eth_blockNumber') {
                return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => '0x10']);
            }
            // Only the official USDC contract is asked for, as an ERC-20 transfer.
            $this->assertSame(['erc20'], $req['params'][0]['category']);
            $this->assertSame(['0xA0b86991c6218b36c1d19D4a2e9Eb0cE3606eB48'], $req['params'][0]['contractAddresses']);

            return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['transfers' => [[
                'blockNum' => '0xa', 'hash' => '0xusdctx', 'from' => '0xc', 'to' => '0xABC',
                'rawContract' => ['value' => '0x'.BigInteger::of($this->units($u->crypto_amount, 6))->toBase(16), 'decimal' => '0x6'],
            ]]]]);
        };
        $u = $this->check($u);
        $this->assertSame(['confirmed', 7, $u->crypto_amount], [$u->status, $u->current_confirmations, $u->received_amount]);
    }

    public function test_sol_reference_and_balance_change(): void
    {
        $p = $this->pay(['amount_jpy' => 2000, 'currency' => 'SOL']);   // 0.1 SOL
        $lamports = (int) $this->units($p->crypto_amount, 9);
        Http::fake(['api.mainnet-beta.solana.com' => function ($req) use ($p, $lamports) {
            if ($req['method'] === 'getSignaturesForAddress') {
                if ($req['params'][0] === 'SoLaddr') {   // the same transfer is listed on the address too
                    return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => [
                        ['signature' => 'goodSig', 'slot' => 2, 'err' => null, 'confirmationStatus' => 'confirmed', 'blockTime' => now()->timestamp],
                    ]]);
                }
                $this->assertSame($p->sol_reference, $req['params'][0]);

                return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => [
                    ['signature' => 'failedSig', 'slot' => 1, 'err' => ['InstructionError' => [0, 'x']], 'confirmationStatus' => 'finalized'],
                    ['signature' => 'goodSig', 'slot' => 2, 'err' => null, 'confirmationStatus' => 'confirmed'],
                ]]);
            }

            return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => [
                'slot' => 2, 'blockTime' => now()->timestamp,
                'meta' => ['err' => null, 'preBalances' => [5000000000, 0, 1], 'postBalances' => [5000000000 - $lamports - 5000, $lamports, 1]],
                'transaction' => ['message' => ['accountKeys' => [
                    ['pubkey' => 'Customer', 'signer' => true], ['pubkey' => 'SoLaddr', 'signer' => false], ['pubkey' => $p->sol_reference, 'signer' => false],
                ]]],
            ]]);
        }]);
        $p = $this->check($p);
        $this->assertSame(['confirmed', 1, 'Customer'], [$p->status, $p->current_confirmations, $p->transactions()->first()->from_address]);
        $this->assertSame(1, $p->transactions()->count());
    }

    public function test_sol_sent_without_the_reference_is_matched_by_its_exact_amount(): void
    {
        $p = $this->pay(['amount_jpy' => 2000, 'currency' => 'SOL']);
        $other = $this->pay(['amount_jpy' => 2000, 'currency' => 'SOL']);
        $this->assertNotSame($p->crypto_amount, $other->crypto_amount);
        $mine = (int) $this->units($p->crypto_amount, 9);
        $theirs = (int) $this->units($other->crypto_amount, 9);
        $sig = fn (string $s, int $t) => ['signature' => $s, 'slot' => 2, 'err' => null, 'confirmationStatus' => 'finalized', 'blockTime' => $t];
        Http::fake(['api.mainnet-beta.solana.com' => function ($req) use ($p, $other, $mine, $theirs, $sig) {
            if ($req['method'] === 'getSignaturesForAddress') {
                return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => in_array($req['params'][0], [$p->sol_reference, $other->sol_reference], true) ? []
                    : [$sig('old', now()->subHours(3)->timestamp), $sig('theirs', now()->timestamp), $sig('mine', now()->timestamp)]]);
            }
            $lamports = ['old' => $mine, 'theirs' => $theirs, 'mine' => $mine][$req['params'][0]];

            return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => [
                'slot' => 2, 'blockTime' => now()->timestamp,
                'meta' => ['err' => null, 'preBalances' => [9000000000, 0], 'postBalances' => [9000000000 - $lamports - 5000, $lamports]],
                'transaction' => ['message' => ['accountKeys' => [['pubkey' => 'Customer'], ['pubkey' => 'SoLaddr']]]],
            ]]);
        }]);
        $p = $this->check($p);
        $this->assertSame(['confirmed', 32], [$p->status, $p->current_confirmations]);
        $this->assertSame(['mine'], $p->transactions()->pluck('tx_hash')->all());
        $this->assertSame(['theirs'], $this->check($other)->transactions()->pluck('tx_hash')->all());
    }

    public function test_checks_are_throttled(): void
    {
        $p = $this->pay(['amount_jpy' => 5000, 'currency' => 'BTC']);
        $this->fakeBtc([]);
        app(PaymentMonitor::class)->check($p->fresh(), 'terminal', 5);
        app(PaymentMonitor::class)->check($p->fresh(), 'terminal', 5);
        Http::assertSentCount(1);
        $this->travel(6)->seconds();
        app(PaymentMonitor::class)->check($p->fresh(), 'terminal', 5);
        Http::assertSentCount(2);
    }
}
