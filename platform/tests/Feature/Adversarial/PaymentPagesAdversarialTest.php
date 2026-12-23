<?php

namespace Tests\Feature\Adversarial;

use App\Models\ApiKey;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Services\Payments\TestPayments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/**
 * The customer payment pages, attacked through the states a payment goes through: expired, canceled,
 * already paid, money on the way. A customer can never pay twice for one single-use link or reopen a
 * finished payment, and two customers paying the same amount are always told different amounts.
 */
class PaymentPagesAdversarialTest extends TestCase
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
        Mail::fake();
    }

    private function api(string $key)
    {
        Cache::flush();

        return $this->flushHeaders()->withHeaders(['Authorization' => "Bearer {$key}", 'Accept' => 'application/json']);
    }

    private function page()
    {
        Cache::flush();

        return $this->flushHeaders();
    }

    /** A single-use link paid once cannot be paid again: not by reopening it, not by a forged POST, not in another currency. */
    public function test_a_single_use_link_cannot_be_paid_twice(): void
    {
        $url = $this->api($this->test)->postJson('/api/v1/payment_links', ['amount_jpy' => 1200, 'description' => '回数券'])->assertCreated()->json('url');
        $token = basename((string) parse_url($url, PHP_URL_PATH));
        $this->page()->post("/l/$token", ['currency' => 'ETH'])->assertRedirect();
        $first = Payment::anyMode()->sole();
        // A double tap, or choosing another coin while the first is open, gives back the open payment.
        $this->page()->post("/l/$token", ['currency' => 'ETH'])->assertRedirect(route('pay.show', $first));
        $this->page()->post("/l/$token", ['currency' => 'BTC'])->assertRedirect(route('pay.show', $first));
        $this->assertSame(1, Payment::anyMode()->count());

        app(TestPayments::class)->confirm(app(TestPayments::class)->detect($first, null, 'test'), 'test');
        $this->assertContains($first->fresh()->status, PaymentLink::COMPLETED);
        foreach (['ETH', 'BTC', 'SOL'] as $c) {
            $r = $this->page()->from("/l/$token")->post("/l/$token", ['currency' => $c]);
            $r->assertRedirect("/l/$token")->assertSessionHas('error');
        }
        $this->assertSame(1, Payment::anyMode()->count());
        $this->page()->get("/l/$token")->assertOk();
    }

    /** Expired and canceled payments stay finished: no currency change, no cancel, no test detection, and the page says so. */
    public function test_finished_payments_cannot_be_reopened(): void
    {
        $exp = $this->api($this->test)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->json('id');
        $can = $this->api($this->test)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->json('id');
        $this->api($this->test)->postJson("/api/v1/payments/$can/cancel")->assertOk();
        $this->travel(16)->minutes();
        $this->page()->get("/pay/$exp/status")->assertOk();      // the status poll notices the end of the rate lock
        $this->assertSame('expired', Payment::anyMode()->where('public_id', $exp)->value('status'));

        foreach ([$exp => 'expired', $can => 'canceled'] as $id => $status) {
            $this->page()->get("/pay/$id")->assertOk()->assertDontSee('data:image/svg', false);   // no QR to pay into
            foreach (['detect', 'confirm', 'underpay'] as $action) {
                $r = $this->page()->post("/pay/$id/test/$action");
                $this->assertLessThan(500, $r->getStatusCode(), "$status $action");
            }
            $this->assertLessThan(500, $this->page()->post("/pay/$id/currency", ['currency' => 'BTC'])->getStatusCode());
            $this->assertLessThan(500, $this->page()->post("/pay/$id/cancel")->getStatusCode());
            $this->assertSame($status, Payment::anyMode()->where('public_id', $id)->value('status'), $id);
            $this->assertSame('ETH', Payment::anyMode()->where('public_id', $id)->value('currency'));
        }
    }

    /** Once money is seen, the customer page cannot switch the coin or cancel. */
    public function test_money_on_the_way_locks_the_payment(): void
    {
        $id = $this->api($this->test)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->json('id');
        $this->page()->post("/pay/$id/test/detect")->assertRedirect();
        $this->assertSame('detected', Payment::anyMode()->where('public_id', $id)->value('status'));
        $this->page()->post("/pay/$id/cancel")->assertSessionHas('error');
        $this->page()->post("/pay/$id/currency", ['currency' => 'BTC']);
        $p = Payment::anyMode()->where('public_id', $id)->first();
        $this->assertSame(['detected', 'ETH'], [$p->status, $p->currency]);
        // A live payment cannot be pushed along from the customer page at all.
        $live = $this->api($this->live)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->json('id');
        foreach (['detect', 'confirm', 'expire', 'delay', 'underpay'] as $action) {
            $this->assertSame(404, $this->page()->post("/pay/$live/test/$action")->getStatusCode(), $action);
        }
        $this->assertSame('awaiting_payment', Payment::where('public_id', $live)->value('status'));
    }

    /** Two customers paying the same amount at once are asked for different amounts (the tail tells them apart). */
    public function test_same_amount_payments_get_distinct_amounts(): void
    {
        $amounts = [];
        foreach (range(1, 12) as $i) {
            $r = $this->api($this->live)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->assertCreated();
            $amounts[] = (string) $r->json('crypto_amount');
        }
        $this->assertCount(12, array_unique($amounts), implode(',', $amounts));
        $tags = [];
        foreach (range(1, 5) as $i) {
            $tags[] = $this->api($this->live)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'XRP'])->assertCreated()->json('pay_to.destination_tag');
        }
        $this->assertCount(5, array_unique(array_filter($tags, fn ($t) => $t !== null)));
    }

    /** Receipt mail: typed on a phone it goes out once; repeats and odd addresses do not send more mail. */
    public function test_receipt_requests_under_abuse(): void
    {
        $id = $this->api($this->live)->postJson('/api/v1/payments', ['amount_jpy' => 1000, 'currency' => 'ETH'])->json('id');
        $p = Payment::where('public_id', $id)->first();
        // Not paid yet: no receipt.
        $this->assertSame(409, $this->page()->post("/pay/$id/receipt", ['email' => 'c@example.com'])->getStatusCode());
        $p->forceFill(['status' => 'confirmed'])->save();
        foreach ([['x@example.com'], "a@b.c\r\nBcc: x@y.z", str_repeat('a', 300).'@example.com', ''] as $i => $bad) {
            $r = $this->page()->post("/pay/$id/receipt", ['email' => $bad]);
            $this->assertLessThan(500, $r->getStatusCode(), "#$i");
            $this->assertNull($p->fresh()->receipt_sent_at, "#$i");
        }
        $this->page()->post("/pay/$id/receipt", ['email' => 'ＣＵＳＴＯＭＥＲ＠ｅｘａｍｐｌｅ．ｃｏｍ '])->assertRedirect(route('pay.show', $p))->assertSessionHasNoErrors();
        $this->assertNotNull($p->fresh()->receipt_sent_at);
        $this->assertSame('customer@example.com', mb_strtolower($p->fresh()->customer_email));
        $this->assertSame(409, $this->page()->post("/pay/$id/receipt", ['email' => 'other@example.com'])->getStatusCode());
        $this->assertSame('customer@example.com', mb_strtolower($p->fresh()->customer_email));
    }

    /** Terminal (in-store) payments have no public page: their IDs lead nowhere. */
    public function test_in_store_payments_have_no_public_page(): void
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'ETH']);
        foreach (['', '/status', '/receipt'] as $suffix) {
            $this->assertSame(404, $this->page()->get("/pay/{$p->public_id}$suffix")->getStatusCode(), $suffix);
        }
        foreach (['/cancel', '/currency', '/receipt'] as $suffix) {
            $this->assertSame(404, $this->page()->post("/pay/{$p->public_id}$suffix", ['currency' => 'BTC', 'email' => 'x@example.com'])->getStatusCode(), $suffix);
        }
        $this->assertSame('awaiting_payment', $p->fresh()->status);
    }
}
