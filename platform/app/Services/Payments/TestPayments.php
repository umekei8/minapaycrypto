<?php

namespace App\Services\Payments;

use App\Models\Currency;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Test mode: reproduces what the chain would do, through the real state machine (PaymentMonitor),
 * so test payments move, fire webhooks and expire exactly like real ones. Test payments only.
 */
class TestPayments
{
    public function __construct(private PaymentMonitor $monitor) {}

    /** A transfer arrives (default: what is still missing; less = underpaid, more = overpaid). */
    public function detect(Payment $payment, ?string $amount, string $source): Payment
    {
        return DB::transaction(function () use ($payment, $amount, $source) {
            $p = $this->lock($payment, ['awaiting_payment', 'detected', 'underpaid'], __('送金を検知できるのは、送金待ち・検知済み・不足入金の決済です。'));
            if ($p->expires_at->isPast()) {
                throw new PaymentException('invalid_state', __('この決済は有効期限が切れています。'), 409);
            }
            $decimals = (int) Currency::where('code', $p->currency)->value('decimals');
            $missing = BigDecimal::of($p->crypto_amount)->minus(BigDecimal::of($p->received_amount ?? '0'));
            try {
                $value = $amount !== null && $amount !== '' ? BigDecimal::of($amount) : ($missing->isPositive() ? $missing : BigDecimal::of($p->crypto_amount));
            } catch (MathException) {
                throw new PaymentException('parameter_invalid', 'amount は数値の文字列で指定してください（例 "0.0001"）。');
            }
            $value = $value->strippedOfTrailingZeros();
            if (! $value->isPositive() || $value->getScale() > $decimals) {
                throw new PaymentException('parameter_invalid', "amount は0より大きく、小数点以下{$decimals}桁以内で指定してください。");
            }
            PaymentTransaction::create(['payment_id' => $p->id, 'tx_hash' => 'test_'.Str::random(40), 'amount' => (string) $value,
                'confirmations' => 0, 'detected_at' => now(), 'status' => 'pending']);

            return $this->monitor->settle($p, $source);

        });
    }

    /** The transfers reach the required confirmations (a full transfer is detected first if none was). */
    public function confirm(Payment $payment, string $source): Payment
    {
        return DB::transaction(function () use ($payment, $source) {
            $p = $this->lock($payment, ['awaiting_payment', 'detected'], __('確定できるのは、送金待ち・検知済みの決済です（不足入金は、不足分を検知させてから確定してください）。'));
            if ($p->status === 'awaiting_payment') {
                $p = $this->detect($p, null, $source);
                if ($p->status !== 'detected') {
                    return $p;   // no confirmations needed in this mode: already confirmed
                }
            }
            $p->transactions()->update(['confirmations' => $p->required_confirmations, 'status' => 'confirmed']);

            return $this->monitor->settle($p, $source);

        });
    }

    /** Half of the asked amount (the payment page's 「不足入金」 button). */
    public function half(Payment $payment): string
    {
        $decimals = (int) Currency::where('code', $payment->currency)->value('decimals');

        return (string) BigDecimal::of($payment->crypto_amount ?? '0')->dividedBy(2, $decimals, RoundingMode::Down);
    }

    /** Confirmations take longer than usual: sends payment.confirmation_delayed (the payment stays detected). */
    public function delay(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment) {
            $p = $this->lock($payment, ['detected'], __('承認の遅延を再現できるのは、検知済み（承認待ち）の決済です。'));
            app(Alerts::class)->delayed($p);

            return $p;

        });
    }

    /** The transfers turn out invalid on chain (reverted, or dropped before confirmation): sends payment.failed. */
    public function fail(Payment $payment, string $source): Payment
    {
        return DB::transaction(function () use ($payment, $source) {
            $p = $this->lock($payment, ['detected', 'underpaid'], __('失敗を再現できるのは、検知済み・不足入金の決済です。'));
            $p->transactions()->update(['status' => 'dropped']);

            return $this->monitor->settle($p, $source);

        });
    }

    /** The payment runs out of time now. */
    public function expire(Payment $payment, string $source): Payment
    {
        return DB::transaction(function () use ($payment, $source) {
            $p = $this->lock($payment, ['requires_currency', 'awaiting_payment', 'underpaid'], __('期限切れにできるのは、通貨選択前・送金待ち・不足入金の決済です。'));
            if ($p->status === 'requires_currency') {
                $p->moveTo('expired', $source);

                return $p;
            }
            $p->forceFill(['expires_at' => now()->subSecond()])->save();

            return $this->monitor->settle($p, $source);
        });
    }

    private function lock(Payment $payment, array $allowed, string $message): Payment
    {
        if ($payment->livemode) {
            throw new PaymentException('livemode_not_allowed', __('テスト操作はテストモードの決済にだけ使えます。'));
        }
        $p = Payment::anyMode()->whereKey($payment->id)->lockForUpdate()->first();   // callers run in a transaction: no double transfers
        if (! in_array($p->status, $allowed, true)) {
            throw new PaymentException('invalid_state', $message, 409);
        }

        return $p;
    }
}
