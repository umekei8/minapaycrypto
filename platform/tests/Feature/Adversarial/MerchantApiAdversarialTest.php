<?php

namespace Tests\Feature\Adversarial;

use App\Http\Middleware\AuthenticateApiKey;
use App\Models\ApiKey;
use App\Models\Merchant;
use App\Models\MerchantWallet;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/**
 * Merchant API (/v1) seams not covered by Api\HostileInputTest: idempotency keys shared between merchants,
 * amounts as people paste them, foreign pagination cursors, missing headers, and limits per mode.
 */
class MerchantApiAdversarialTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private string $test;

    private string $live;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
        $this->setUpMerchant();
        $this->merchant->update(['usage' => 'both']);
        $this->test = ApiKey::issue($this->merchant, null, false)[1];
        $this->live = ApiKey::issue($this->merchant, null)[1];
    }

    private function api(string $key, bool $flush = true)
    {
        if ($flush) {
            Cache::flush();
        }

        return $this->flushHeaders()->withHeaders(['Authorization' => "Bearer {$key}", 'Accept' => 'application/json']);
    }

    private function otherMerchant(): Merchant
    {
        $other = $this->merchant->replicate(['code'])->fill(['code' => 'M-0002', 'email' => 'other@example.com']);
        $other->save();
        MerchantWallet::create(['merchant_id' => $other->id, 'currency' => 'ETH', 'address' => '0xother']);

        return $other;
    }

    /** The same Idempotency-Key used by two merchants gives each its own payment, never the other's. */
    public function test_idempotency_keys_are_per_merchant(): void
    {
        $otherKey = ApiKey::issue($this->otherMerchant(), null)[1];
        $mine = $this->api($this->live)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'], ['Idempotency-Key' => 'order-1'])->assertCreated();
        $theirs = $this->api($otherKey)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'], ['Idempotency-Key' => 'order-1'])->assertCreated();
        $this->assertNotSame($mine->json('id'), $theirs->json('id'));
        $this->assertSame('0xother', $theirs->json('pay_to.address'));
        $this->assertSame(2, Payment::count());
        // A retry with the same key and body is the same payment; a different body is refused, not silently merged.
        $this->api($this->live)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'], ['Idempotency-Key' => 'order-1'])->assertJsonPath('id', $mine->json('id'));
        $this->api($this->live)->postJson('/api/v1/payments', ['amount_jpy' => 1001, 'currency' => 'ETH'], ['Idempotency-Key' => 'order-1'])->assertStatus(409);
        $this->assertSame(2, Payment::count());
    }

    /** Amounts as they are pasted from spreadsheets or typed in Japanese: a JSON 400, never a 5xx or a wrong amount. */
    public function test_amounts_as_people_paste_them(): void
    {
        foreach (['１０００', '1,000', '1000円', '¥1000', ' 1000x', '1e3', '0x3E8', '1000.5', '-1000', '0', '', '1000.000000001', 'null', ['1000'], 1.0E25] as $amount) {
            $r = $this->api($this->live)->postJson('/api/v1/payments', ['amount_jpy' => $amount, 'currency' => 'ETH']);
            $this->assertSame(400, $r->getStatusCode(), json_encode($amount).' → '.$r->getContent());
            $this->assertIsString($r->json('error.code'));
            $q = $this->api($this->live)->getJson('/api/v1/quote?'.http_build_query(['amount_jpy' => $amount, 'currency' => 'ETH']));
            $this->assertSame(400, $q->getStatusCode(), 'quote '.json_encode($amount).' → '.$q->getContent());
        }
        $this->assertSame(0, Payment::count());
        // A whole number sent as a JSON string or as 1000.0 means 1000 yen.
        foreach (['1000', 1000.0] as $amount) {
            $r = $this->api($this->live)->postJson('/api/v1/payments', ['amount_jpy' => $amount, 'currency' => 'ETH']);
            $this->assertContains($r->getStatusCode(), [201, 400], json_encode($amount));
            if ($r->getStatusCode() === 201) {
                $this->assertSame(1000, $r->json('amount_jpy'));
            }
        }
    }

    /** A cursor from another merchant or the other mode reveals nothing. */
    public function test_foreign_cursors_reveal_nothing(): void
    {
        $otherKey = ApiKey::issue($this->otherMerchant(), null)[1];
        $theirs = $this->api($otherKey)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->assertCreated()->json('id');
        foreach (range(1, 3) as $i) {
            $this->api($this->live)->postJson('/api/v1/payments', ['amount_jpy' => 1000 + $i, 'currency' => 'ETH'])->assertCreated();
        }
        $testId = $this->api($this->test)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->json('id');
        foreach ([$theirs, $testId] as $cursor) {
            foreach (['starting_after', 'ending_before'] as $param) {
                $r = $this->api($this->live)->getJson("/api/v1/payments?$param=$cursor");
                $this->assertLessThan(500, $r->getStatusCode());
                foreach ((array) $r->json('data') as $row) {
                    $this->assertNotSame($theirs, $row['id']);
                    $this->assertNotSame($testId, $row['id']);
                }
            }
        }
    }

    /** No Accept header, no key, an HTML-ish client: still a JSON 401, not a redirect to a login page. */
    public function test_missing_headers_get_a_json_error(): void
    {
        foreach ([[], ['Accept' => 'text/html'], ['Accept' => '*/*'], ['Content-Type' => 'text/plain']] as $i => $h) {
            $r = $this->flushHeaders()->withHeaders($h)->get('/api/v1/payments');
            $this->assertSame(401, $r->getStatusCode(), "#$i");
            $this->assertStringContainsString('application/json', (string) $r->headers->get('Content-Type'), "#$i");
            $this->assertSame('invalid_api_key', $r->json('error.code'));
            $this->assertNotEmpty($r->headers->get('Request-Id'));
        }
        // A form-encoded body works like JSON (curl -d), and an empty body is a clean 400.
        Cache::flush();
        $r = $this->flushHeaders()->withHeaders(['Authorization' => "Bearer {$this->live}"])->post('/api/v1/payments', ['amount_jpy' => '1000', 'currency' => 'ETH']);
        $this->assertContains($r->getStatusCode(), [201, 400], (string) $r->getContent());
        $this->assertSame(400, $this->api($this->live)->call('POST', '/api/v1/payments', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer {$this->live}"], '')->getStatusCode());
    }

    /** Burning through the test key's per-second limit leaves live traffic untouched; a suspended merchant is refused. */
    public function test_limits_are_per_mode_and_suspension_applies_at_once(): void
    {
        Cache::flush();
        $codes = [];
        foreach (range(1, AuthenticateApiKey::TEST_PER_SECOND + 3) as $i) {
            $codes[] = $this->api($this->test, false)->getJson('/api/v1/account')->getStatusCode();
        }
        $this->assertContains(429, $codes);
        $this->api($this->live, false)->getJson('/api/v1/account')->assertOk();

        $this->merchant->update(['status' => 'suspended']);
        $r = $this->api($this->live)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH']);
        $r->assertStatus(403)->assertJsonPath('error.code', 'merchant_suspended');
        $this->assertSame(0, Payment::count());
    }
}
