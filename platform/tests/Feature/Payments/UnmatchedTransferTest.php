<?php

namespace Tests\Feature\Payments;

use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\PaymentAlert;
use App\Models\UnmatchedTransfer;
use App\Services\Chain\BitcoinWatcher;
use App\Services\Chain\ChainWatcher;
use App\Services\Chain\EthereumWatcher;
use App\Services\Chain\Observed;
use App\Services\Chain\SolanaWatcher;
use App\Services\Chain\XrplWatcher;
use App\Services\Payments\PaymentMonitor;
use App\Services\Payments\UnmatchedScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Money that reaches a merchant's address but matches no payment is recorded, alerted, shown to
 * the operator and the merchant, and can be assigned to the payment it was meant for.
 */
class UnmatchedTransferTest extends TestCase
{
    use PaymentFixtures;
    use RefreshDatabase;

    /** @var list<Observed> what the address of shows on the fake chain (other addresses show nothing) */
    public array $chain = [];

    public ?string $chainCurrency = null;

    /** @var list<Observed> what a payment's own query finds */
    public array $matched = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMerchant();
        $fake = new class($this) implements ChainWatcher
        {
            public function __construct(private UnmatchedTransferTest $test) {}

            public function incoming(Payment $payment): array
            {
                return $this->test->matched;
            }

            public function allIncoming(string $currency, string $address, Carbon $since, array $skip = []): array
            {
                if ($this->test->chainCurrency && $currency !== $this->test->chainCurrency) {
                    return [];
                }

                return array_values(array_filter($this->test->chain, fn ($o) => $o->occurredAt->gte($since) && ! in_array($o->txHash, $skip, true)));
            }
        };
        foreach ([BitcoinWatcher::class, EthereumWatcher::class, SolanaWatcher::class, XrplWatcher::class] as $class) {
            $this->app->instance($class, $fake);
        }
    }

    private function scan(): int
    {
        return app(UnmatchedScanner::class)->run();
    }

    private function admin(string $role = 'admin'): AdminUser
    {
        return AdminUser::create(['name' => '運営', 'email' => "{$role}@example.com", 'password' => 'correct-horse-42', 'role' => $role]);
    }

    public function test_a_stray_transfer_is_recorded_once_after_the_grace_period_and_alerted(): void
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'XRP']);
        $this->chain = [new Observed('stray-1', '3.2', 'rSender', 1, 1, now()->subMinute())];

        $this->assertSame(0, $this->scan(), 'too recent: the normal matching goes first');

        $this->travel(UnmatchedScanner::GRACE_MINUTES)->minutes();
        $this->assertSame(1, $this->scan());
        $this->assertSame(0, $this->scan(), 'recorded once');

        $row = UnmatchedTransfer::firstOrFail();
        $this->assertSame([$this->merchant->id, 'XRP', $p->pay_to_address, 'open'], [$row->merchant_id, $row->currency, $row->address, $row->status]);
        $alert = PaymentAlert::open()->where('type', 'unmatched')->firstOrFail();
        $this->assertSame([$this->merchant->id, 'XRP', null], [$alert->merchant_id, $alert->currency, $alert->payment_id]);
    }

    public function test_transfers_of_payments_and_older_ones_are_not_recorded(): void
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $this->matched = [new Observed('paid-1', (string) $p->crypto_amount, 'bc1qcustomer', 1, 1, now())];
        app(PaymentMonitor::class)->check($p->fresh(), 'test');
        $this->assertSame('confirmed', $p->fresh()->status);

        $this->chain = [
            new Observed('paid-1', (string) $p->crypto_amount, 'bc1qcustomer', 1, 1, now()),
            new Observed('before-any-payment', '0.01', 'bc1qold', 1, 1, now()->subDays(1)),
        ];
        $this->travel(UnmatchedScanner::GRACE_MINUTES + 1)->minutes();
        $this->assertSame(0, $this->scan());
        $this->assertSame(0, UnmatchedTransfer::count());
    }

    public function test_a_recorded_transfer_that_a_payment_later_matches_is_marked_matched(): void
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'SOL']);
        $this->chain = [new Observed('late-1', (string) $p->crypto_amount, 'SoLsender', 1, 1, now())];
        $this->travel(UnmatchedScanner::GRACE_MINUTES + 1)->minutes();
        $this->assertSame(1, $this->scan());
        $this->assertTrue(PaymentAlert::open()->where('type', 'unmatched')->exists());

        $this->matched = $this->chain;
        app(PaymentMonitor::class)->check($p->fresh(), 'test');

        $this->assertSame('confirmed', $p->fresh()->status);
        $this->assertSame('matched', UnmatchedTransfer::firstOrFail()->status);
        $this->assertFalse(PaymentAlert::open()->where('type', 'unmatched')->exists(), 'nothing is left open, so the alert closes');
    }

    public function test_the_operator_assigns_a_transfer_and_the_payment_completes(): void
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'XRP']);
        $other = $this->pay(['amount_jpy' => 1000, 'currency' => 'BTC']);
        $this->chainCurrency = 'XRP';
        $this->chain = [new Observed('stray-2', (string) $p->crypto_amount, 'rSender', 1, 1, now())];
        $this->travel(UnmatchedScanner::GRACE_MINUTES + 1)->minutes();
        $this->scan();
        $row = UnmatchedTransfer::firstOrFail();
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->get('/admin/unmatched')->assertOk()->assertSee('stray-2')->assertSee('テスト店');
        $this->actingAs($this->admin('viewer'), 'admin')->post("/admin/unmatched/{$row->id}/assign", ['payment' => $p->public_id, 'note' => 'x'])->assertForbidden();
        $this->actingAs($admin, 'admin')->post("/admin/unmatched/{$row->id}/assign", ['payment' => $other->public_id, 'note' => '顧客の申告'])
            ->assertSessionHasErrors('payment');
        $this->actingAs($admin, 'admin')->post("/admin/unmatched/{$row->id}/assign", ['payment' => $p->public_id, 'note' => '顧客の申告'])
            ->assertRedirect(route('admin.payments.show', $p));

        $p->refresh();
        $this->assertSame('confirmed', $p->status);
        $this->assertSame(['assigned', $p->id], [$row->fresh()->status, $row->fresh()->payment_id]);
        $this->assertSame(1, $p->transactions()->where('tx_hash', 'stray-2')->count());
        $this->assertTrue(AuditLog::where('action', 'unmatched.assigned')->exists());
        $this->assertFalse(PaymentAlert::open()->where('type', 'unmatched')->exists());
        $this->actingAs($admin, 'admin')->post("/admin/unmatched/{$row->id}/dismiss", ['reason' => 'x'])->assertStatus(409);
    }

    public function test_the_operator_dismisses_a_transfer_and_the_merchant_sees_it(): void
    {
        $this->pay(['amount_jpy' => 1000, 'currency' => 'ETH']);
        $this->chain = [new Observed('stray-3', '0.5', '0xsender', 1, 1, now())];
        $this->travel(UnmatchedScanner::GRACE_MINUTES + 1)->minutes();
        $this->scan();
        $row = UnmatchedTransfer::firstOrFail();

        $owner = MerchantUser::create(['merchant_id' => $this->merchant->id, 'name' => '山田', 'email' => 'shop@example.com', 'password' => 'correct-horse-42']);
        $this->actingAs($owner, 'merchant')->get('/merchant/unmatched')->assertOk()->assertSee('stray-3');
        $this->actingAs($owner, 'merchant')->get('/merchant')->assertOk()->assertSee('どの決済とも照合できない入金が1件');
        $this->actingAs($this->admin('super'), 'admin')->get('/admin')->assertOk()->assertSee('未照合の入金');

        $this->actingAs($this->admin(), 'admin')->post("/admin/unmatched/{$row->id}/dismiss", ['reason' => '加盟店の自己送金'])->assertSessionHas('status');
        $this->assertSame('dismissed', $row->fresh()->status);
        $this->assertFalse(PaymentAlert::open()->where('type', 'unmatched')->exists());
    }

    public function test_money_sent_after_the_cashier_canceled_can_be_assigned_and_completed(): void
    {
        $p = $this->pay(['amount_jpy' => 1000, 'currency' => 'XRP']);
        $p->moveTo('canceled', 'terminal');
        $this->chain = [new Observed('after-cancel', (string) $p->crypto_amount, 'rSender', 1, 1, now())];
        $this->travel(UnmatchedScanner::GRACE_MINUTES + 1)->minutes();
        $this->assertSame(1, $this->scan());
        $row = UnmatchedTransfer::firstOrFail();
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->post("/admin/unmatched/{$row->id}/assign", ['payment' => $p->public_id, 'note' => '取消後に送金'])
            ->assertRedirect(route('admin.payments.show', $p));
        $this->assertSame(['canceled', (string) $p->crypto_amount], [$p->fresh()->status, (string) $p->fresh()->received_amount]);

        $this->actingAs($admin, 'admin')->post(route('admin.payments.complete', $p), ['reason' => '取消後に入金を確認'])->assertSessionHas('status');
        $this->assertSame('confirmed', $p->fresh()->status);
    }
}
