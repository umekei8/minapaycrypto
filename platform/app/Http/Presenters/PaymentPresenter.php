<?php

namespace App\Http\Presenters;

use App\Models\Currency;
use App\Models\Payment;
use App\Support\Chains;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/** The Payment object of the API (see the mockup's API reference). Amounts are strings. */
class PaymentPresenter
{
    public static function present(Payment $p, bool $withTransactions = true): array
    {
        $decimals = $p->currency ? (int) Currency::where('code', $p->currency)->value('decimals') : 0;
        $out = [
            'id' => $p->public_id,
            'object' => 'payment',
            'status' => $p->status,
            'amount_jpy' => $p->amount_jpy,
            'total_jpy' => $p->total_jpy,
            'currency' => $p->currency,
            'crypto_amount' => $p->crypto_amount !== null ? self::amount($p->crypto_amount, $decimals) : null,
            'rate_jpy' => $p->rate_jpy !== null ? self::trim($p->rate_jpy) : null,
            'network' => $p->network,
            'pay_to' => $p->pay_to_address ? array_filter([
                'address' => $p->pay_to_address,
                'destination_tag' => $p->destination_tag,
                'reference' => $p->sol_reference,
            ], fn ($v) => $v !== null) : null,
            'payment_uri' => self::uri($p, $decimals),
            'received_amount' => $p->received_amount !== null ? self::trim($p->received_amount) : null,
            // A payment just created has no DB defaults loaded yet: send what a later GET returns.
            'confirmations' => ['current' => (int) ($p->current_confirmations ?? 0), 'required' => $p->required_confirmations],
            'mode' => $p->mode,
            'platform_fee' => ['payer' => $p->fee_payer, 'amount_jpy' => $p->fee_jpy],
            'refund_status' => $p->refund_status ?? 'none',
            'description' => $p->description,
            'order_id' => $p->order_id,
            'expires_at' => self::time($p->expires_at),
            'rate_locked_until' => self::time($p->rate_locked_until),
            'detected_at' => self::time($p->detected_at),
            'confirmed_at' => self::time($p->confirmed_at),
            'metadata' => $p->metadata ?? (object) [],
            'livemode' => $p->livemode,
            'created' => self::time($p->created_at),
        ];
        if ($withTransactions) {
            $out['transactions'] = $p->transactions()->orderBy('id')->get()->map(fn ($t) => [
                'tx_hash' => $t->tx_hash, 'amount' => self::trim($t->amount), 'from' => $t->from_address,
                'confirmations' => $t->confirmations, 'status' => $t->status, 'detected_at' => self::time($t->detected_at),
            ])->all();
        }

        return $out;
    }

    /** What merchants see through the API and webhooks: the payment object plus channel, URLs and the customer's e-mail. */
    public static function merchant(Payment $p, bool $withTransactions = true): array
    {
        return self::present($p, $withTransactions) + [
            'channel' => $p->channel,
            'checkout_url' => in_array($p->channel, ['api', 'link', 'invoice', 'tag'], true) ? route('pay.show', $p) : null,
            'customer_email' => $p->customer_email,
            'success_url' => $p->success_url, 'cancel_url' => $p->cancel_url,
        ];
    }

    /**
     * Wallet URI for the QR code. Same formats as the current terminal app:
     * BIP-21, EIP-681 (ETH value in wei; ERC-20 transfer), Solana Pay (with the reference), the bare XRP address.
     */
    public static function uri(Payment $p, int $decimals): ?string
    {
        if (! $p->pay_to_address || $p->crypto_amount === null || ! $p->livemode) {
            return null;
        }
        $amount = self::amount($p->crypto_amount, $decimals);
        $plain = self::trim($amount);

        return match ($p->currency) {
            'BTC' => "bitcoin:{$p->pay_to_address}?amount={$plain}",
            'ETH' => "ethereum:{$p->pay_to_address}?value=".BigDecimal::of($amount)->withPointMovedRight(18)->toScale(0),
            // EIP-681 ERC-20 transfer on the watched network's contract (the Sepolia one on staging).
            'JPYC', 'USDC' => ($contract = Chains::contract($p->currency))
                ? "ethereum:{$contract}/transfer?address={$p->pay_to_address}&uint256="
                    .BigDecimal::of($amount)->withPointMovedRight(Chains::TOKENS[$p->currency])->toScale(0)
                : null,
            'SOL' => "solana:{$p->pay_to_address}?amount={$plain}&reference={$p->sol_reference}&label=MinaPay",
            // The bare address: wallets such as Bitget Wallet reject "ripple:…?amount=…&dt=…" as an invalid address.
            // The amount (with its tail) and the tag are shown beside the QR; a transfer without the tag is
            // still matched by its exact amount (XrplWatcher).
            'XRP' => $p->pay_to_address,
            // TRC-20 has no common payment URI: the bare address; the amount is shown beside the QR.
            'USDT' => $p->pay_to_address,
            default => null,
        };
    }

    private static function amount(string $v, int $decimals): string
    {
        return (string) BigDecimal::of($v)->toScale($decimals, RoundingMode::Down);
    }

    /** "0.012300000000000000" → "0.0123" */
    public static function trim(string $v): string
    {
        return str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v;
    }

    private static function time(?Carbon $t): ?string
    {
        return $t?->copy()->setTimezone('Asia/Tokyo')->toIso8601String();
    }
}
