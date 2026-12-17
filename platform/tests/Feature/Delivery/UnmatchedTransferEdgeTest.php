<?php

namespace Tests\Feature\Delivery;

use App\Models\AdminUser;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\UnmatchedTransfer;
use App\Services\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Payments\PaymentFixtures;
use Tests\TestCase;

/** 未照合の入金: assignment can only go to the right payment, once. */
class UnmatchedTransferEdgeTest extends TestCase
{
    use PaymentFixtures, RefreshDatabase;

    private AdminUser $admin;

    private UnmatchedTransfer $transfer;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 503)]);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->setUpMerchant();
        $this->admin = AdminUser::create(['name' => 'a', 'email' => 'a@example.com', 'password' => 'correct-horse-42', 'role' => 'admin']);
        $this->transfer = UnmatchedTransfer::create(['merchant_id' => $this->merchant->id, 'currency' => 'BTC', 'address' => 'bc1qtest', 'tx_hash' => 'stray-1',
            'amount' => '0.001', 'from_address' => 'bc1qsender', 'occurred_at' => now()->subHour()]);
    }

    private function assign(string $paymentId)
    {
        return $this->actingAs($this->admin, 'admin')->post("/admin/unmatched/{$this->transfer->id}/assign", ['payment' => $paymentId, 'note' => '顧客の申告']);
    }

    /** 他の加盟店の決済・完了済みの決済・テストモードの決済・存在しないIDには割り当てられない */
    public function test_wrong_payments_are_refused(): void
    {
        $other = Merchant::create(['code' => 'M-0002', 'business_type' => 'corp', 'company' => '別', 'store_name' => '別店', 'industry' => 'retail',
            'usage' => 'terminal', 'representative' => 'x', 'email' => 'b@example.com', 'phone' => '03', 'enabled_currencies' => ['BTC']]);
        MerchantWallet::create(['merchant_id' => $other->id, 'currency' => 'BTC', 'address' => 'bc1qother']);
        $foreign = app(PaymentService::class)->create($other, ['amount_jpy' => 1000, 'currency' => 'BTC'], 'terminal');
        $done = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $done->forceFill(['status' => 'confirmed', 'received_amount' => $done->crypto_amount, 'confirmed_at' => now()])->save();
        $test = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $test->forceFill(['livemode' => false])->save();
        foreach ([$foreign->public_id, $done->public_id, $test->public_id, 'pay_doesnotexist', '', str_repeat('x', 40), "' OR 1=1 --"] as $id) {
            $this->assign($id)->assertSessionHasErrors('payment');
        }
        $this->assertSame('open', $this->transfer->fresh()->status);
        $this->assertSame(0, $foreign->transactions()->count() + $done->transactions()->count());
    }

    /** 割り当ての理由は必須で、同じ入金を二重に割り当てる（二重送信）と2回目は409になり取引は1件だけ記録される */
    public function test_assignment_needs_a_reason_and_happens_once(): void
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $q = $this->pay(['amount_jpy' => 2000, 'currency' => 'BTC']);
        $this->actingAs($this->admin, 'admin')->post("/admin/unmatched/{$this->transfer->id}/assign", ['payment' => $p->public_id])->assertSessionHasErrors('note');
        $this->assign($p->public_id)->assertRedirect();
        $this->assign($q->public_id)->assertStatus(409);
        $this->assertSame([1, 0], [$p->transactions()->count(), $q->transactions()->count()]);
        $this->assertSame(['assigned', $p->id], [$this->transfer->fresh()->status, (int) $this->transfer->fresh()->payment_id]);
    }

    /** 加盟店の「未照合の入金」画面には自社の入金だけが表示される */
    public function test_merchants_see_only_their_own_unmatched_transfers(): void
    {
        $other = Merchant::create(['code' => 'M-0002', 'business_type' => 'corp', 'company' => '別', 'store_name' => '別店', 'industry' => 'retail',
            'usage' => 'terminal', 'representative' => 'x', 'email' => 'b@example.com', 'phone' => '03', 'enabled_currencies' => ['BTC']]);
        UnmatchedTransfer::create(['merchant_id' => $other->id, 'currency' => 'BTC', 'address' => 'bc1qother', 'tx_hash' => 'stray-other',
            'amount' => '0.002', 'occurred_at' => now()->subHour()]);
        $user = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => 'o', 'email' => 'o@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($user, 'merchant')->get('/merchant/unmatched')->assertOk()->assertSee('stray-1')->assertDontSee('stray-other');
    }
}
