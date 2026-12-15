<?php

declare(strict_types=1);

namespace MinaPay\Tests;

use MinaPay\ApiException;
use MinaPay\ConnectionException;
use MinaPay\MinaPay;
use MinaPay\SignatureException;
use MinaPay\Webhook;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    /** A client whose transport answers from $replies (one per call) and records the requests. */
    private function client(array $replies, array &$sent, array $options = []): MinaPay
    {
        return new MinaPay('sk_test_abc', $options + ['base_url' => 'https://api.example.test', 'transport' => function ($method, $url, $headers, $body) use (&$replies, &$sent) {
            $sent[] = compact('method', 'url', 'headers', 'body');
            $r = array_shift($replies);
            if ($r instanceof \Throwable) {
                throw $r;
            }

            return $r;
        }]);
    }

    public function test_create_sends_json_with_an_idempotency_key(): void
    {
        $sent = [];
        $mp = $this->client([[201, ['request-id' => 'req_1'], '{"id":"pay_1","object":"payment","status":"requires_currency"}']], $sent);
        $p = $mp->payments->create(['amount_jpy' => 5500, 'metadata' => ['order' => '10023']], ['idempotency_key' => 'order-10023']);
        $this->assertSame('pay_1', $p['id']);
        $this->assertSame('POST', $sent[0]['method']);
        $this->assertSame('https://api.example.test/v1/payments', $sent[0]['url']);
        $this->assertSame('Bearer sk_test_abc', $sent[0]['headers']['Authorization']);
        $this->assertSame('order-10023', $sent[0]['headers']['Idempotency-Key']);
        $this->assertSame(['amount_jpy' => 5500, 'metadata' => ['order' => '10023']], json_decode($sent[0]['body'], true));
        $this->assertFalse($mp->isLivemode());
    }

    public function test_query_and_errors(): void
    {
        $sent = [];
        $mp = $this->client([[400, ['request-id' => 'req_9'], '{"error":{"type":"invalid_request_error","code":"parameter_invalid","message":"bad","param":"amount_jpy"}}']], $sent);
        try {
            $mp->payments->all(['status' => 'confirmed', 'created[gte]' => '2026-12-01']);
            $this->fail('no exception');
        } catch (ApiException $e) {
            $this->assertSame([400, 'invalid_request_error', 'parameter_invalid', 'amount_jpy', 'req_9', 'bad'],
                [$e->httpStatus, $e->type, $e->errorCode, $e->param, $e->requestId, $e->getMessage()]);
        }
        $this->assertSame('https://api.example.test/v1/payments?status=confirmed&created%5Bgte%5D=2026-12-01', $sent[0]['url']);
    }

    public function test_retries_keep_the_same_idempotency_key(): void
    {
        $sent = [];
        $mp = $this->client([new ConnectionException('reset'), [503, [], '{}'], [200, [], '{"id":"pay_1","object":"payment"}']], $sent);
        $this->assertSame('pay_1', $mp->payments->cancel('pay_1')['id']);
        $this->assertCount(3, $sent);
        $this->assertSame($sent[0]['headers']['Idempotency-Key'], $sent[2]['headers']['Idempotency-Key']);

        $sent = [];
        $mp = $this->client([[429, ['retry-after' => '0'], '{"error":{"type":"rate_limit_error","code":"rate_limited","message":"slow"}}'],
            [429, ['retry-after' => '0'], '{"error":{"type":"rate_limit_error","code":"rate_limited","message":"slow"}}'],
            [429, ['retry-after' => '0'], '{"error":{"type":"rate_limit_error","code":"rate_limited","message":"slow"}}']], $sent);
        $this->expectException(ApiException::class);
        $mp->account();
    }

    public function test_pagination_follows_starting_after(): void
    {
        $sent = [];
        $mp = $this->client([
            [200, [], '{"object":"list","data":[{"id":"pay_3"},{"id":"pay_2"}],"has_more":true}'],
            [200, [], '{"object":"list","data":[{"id":"pay_1"}],"has_more":false}'],
        ], $sent);
        $ids = array_map(fn ($p) => $p['id'], iterator_to_array($mp->payments->each(['limit' => 2]), false));
        $this->assertSame(['pay_3', 'pay_2', 'pay_1'], $ids);
        $this->assertStringEndsWith('limit=2&starting_after=pay_2', $sent[1]['url']);
    }

    public function test_qr_is_returned_as_svg_text(): void
    {
        $sent = [];
        $mp = $this->client([[200, ['content-type' => 'image/svg+xml'], '<svg/>']], $sent);
        $this->assertSame('<svg/>', $mp->payments->qrSvg('pay_1', 200));
        $this->assertSame('https://api.example.test/v1/payments/pay_1/qr?size=200&margin=2', $sent[0]['url']);
    }

    public function test_rejects_a_publishable_looking_key(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new MinaPay('pk_live_x');
    }

    public function test_webhook_signature(): void
    {
        $body = '{"id":"evt_1","object":"event","type":"payment.confirmed","data":{"object":{"id":"pay_1"}}}';
        $t = 1_800_000_000;
        $sig = hash_hmac('sha256', $t.'.'.$body, 'whsec_new');
        $old = hash_hmac('sha256', $t.'.'.$body, 'whsec_old');
        $event = Webhook::constructEvent($body, "t={$t},v1={$old},v1={$sig}", 'whsec_new', now: $t + 10);
        $this->assertSame('payment.confirmed', $event['type']);
        Webhook::verify($body, "t={$t},v1={$old},v1={$sig}", 'whsec_old', now: $t);

        foreach ([["t={$t},v1={$sig}", 'whsec_other', $t], ["t={$t},v1={$sig}", 'whsec_new', $t + 301], ['v1='.$sig, 'whsec_new', $t], ['', 'whsec_new', $t]] as [$h, $secret, $now]) {
            try {
                Webhook::verify($body, $h, $secret, now: $now);
                $this->fail("accepted {$h}");
            } catch (SignatureException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(SignatureException::class);
        Webhook::verify($body.' ', "t={$t},v1={$sig}", 'whsec_new', now: $t);
    }
}
