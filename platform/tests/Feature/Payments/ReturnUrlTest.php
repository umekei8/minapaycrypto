<?php

namespace Tests\Feature\Payments;

use App\Http\Controllers\Public\CheckoutController;
use App\Services\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A completed online payment takes the customer back to the merchant's site by itself, with the result. */
class ReturnUrlTest extends TestCase
{
    use PaymentFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMerchant();
    }

    public function test_the_completed_page_returns_to_the_success_url_with_the_result(): void
    {
        $p = app(PaymentService::class)->create($this->merchant, [
            'amount_jpy' => 1000, 'currency' => 'XRP', 'order_id' => 'A-1', 'success_url' => 'https://shop.example.com/thanks?x=1#top',
        ], 'api');
        $this->assertNull(CheckoutController::returnUrl($p), 'not before completion');

        $p->moveTo('confirmed', 'test', ['confirmed_at' => now(), 'received_amount' => $p->crypto_amount]);
        $url = CheckoutController::returnUrl($p->fresh());
        $this->assertSame("https://shop.example.com/thanks?x=1&payment_id={$p->public_id}&status=confirmed&order_id=A-1#top", $url);

        $this->get(route('pay.show', $p))->assertOk()->assertSee('data-autoreturn="3"', false)->assertSee(e($url), false);
    }
}
