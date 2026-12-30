<?php

namespace App\Services\Payments;

use App\Models\Currency;
use App\Models\FeeRate;
use App\Models\Merchant;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Services\Merchants\OnlineFees;
use App\Services\Rates\RateService;
use App\Services\Webhooks\Events;
use App\Support\Base58;
use App\Support\Tax;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates payments and fixes their amount when the currency is chosen.
 *
 * Money goes straight to the merchant's wallet, so every open payment to one address
 * must be distinguishable on chain:
 *  - SOL: a Solana Pay reference key;
 *  - XRP: a destination tag (or, for a wallet with its own fixed tag, an amount tail);
 *  - BTC / ETH / JPYC / USDC / USDT: a unique tail added to the last digits of the amount.
 */
class PaymentService
{
    public const DEFAULT_EXPIRES_IN = 3600;   // payment page: 60 minutes

    public const RATE_LOCK_SECONDS = 900;     // after the currency is chosen: 15 minutes

    public const MAX_AMOUNT_JPY = 10_000_000;

    /** Shown as the destination of test payments: obviously not an address. */
    public const TEST_ADDRESS = 'TEST-MODE-DO-NOT-SEND';

    public function __construct(private RateService $rates) {}

    /**
     * @param  array{amount_jpy:int, currency?:?string, mode?:?string, fee_payer?:?string, description?:?string,
     *     order_id?:?string, payment_link_id?:?int, merchant_invoice_id?:?int, payment_button_id?:?int, customer_email?:?string, success_url?:?string, cancel_url?:?string,
     *     expires_in?:?int, metadata?:?array, livemode?:bool}  $input
     */
    public function create(Merchant $merchant, array $input, string $channel, ?int $terminalId = null): Payment
    {
        if (! $merchant->isActive()) {
            throw new PaymentException('merchant_suspended', __('この加盟店は現在停止中のため、決済を作成できません。'), 403);
        }
        // Live online payments wait for the online initial fee (OnlineFees); test mode and terminals are not affected.
        if (($input['livemode'] ?? true) && $channel !== 'terminal' && $merchant->liveBlocked()) {
            throw new PaymentException('initial_fee_unpaid', $channel === 'api' ? OnlineFees::API_MESSAGE : __(OnlineFees::CUSTOMER_MESSAGE), 403);
        }
        $amount = (int) $input['amount_jpy'];
        if ($amount < 1 || $amount > self::MAX_AMOUNT_JPY) {
            throw new PaymentException('invalid_amount', __('金額は1円以上、:max円以下で指定してください。', ['max' => number_format(self::MAX_AMOUNT_JPY)]));
        }
        $mode = $input['mode'] ?? $merchant->payment_mode;
        $feePayer = $input['fee_payer'] ?? $merchant->fee_payer;
        if (! in_array($mode, ['speed', 'normal', 'security'], true) || ! in_array($feePayer, ['merchant', 'customer'], true)) {
            throw new PaymentException('invalid_request', __('決済モードまたは利用料の負担者の指定が正しくありません。'));
        }
        ['fee_rate' => $feeRate, 'tax_rate' => $taxRate, 'fee_jpy' => $feeJpy] = self::quote($amount, $feePayer);
        $expiresIn = (int) ($input['expires_in'] ?? self::DEFAULT_EXPIRES_IN);
        if ($expiresIn < 300 || $expiresIn > 86400) {
            throw new PaymentException('invalid_request', __('有効期限は300秒から86400秒の間で指定してください。'));
        }

        $payment = DB::transaction(function () use ($merchant, $input, $channel, $terminalId, $amount, $mode, $feePayer, $feeRate, $taxRate, $feeJpy, $expiresIn) {
            $payment = Payment::create([
                'public_id' => 'pay_'.Str::random(20),
                'merchant_id' => $merchant->id, 'channel' => $channel, 'terminal_id' => $terminalId,
                'payment_link_id' => $input['payment_link_id'] ?? null,
                'merchant_invoice_id' => $input['merchant_invoice_id'] ?? null,
                'payment_button_id' => $input['payment_button_id'] ?? null,
                'amount_jpy' => $amount, 'fee_payer' => $feePayer, 'fee_rate' => $feeRate, 'tax_rate' => $taxRate,
                'fee_jpy' => $feeJpy, 'total_jpy' => $amount + $feeJpy, 'mode' => $mode,
                'status' => 'requires_currency', 'expires_at' => now()->addSeconds($expiresIn),
                'description' => $input['description'] ?? null, 'order_id' => $input['order_id'] ?? null,
                'customer_email' => $input['customer_email'] ?? null, 'locale' => $input['locale'] ?? null,
                'success_url' => $input['success_url'] ?? null, 'cancel_url' => $input['cancel_url'] ?? null,
                'metadata' => $input['metadata'] ?? null, 'livemode' => $input['livemode'] ?? true,
            ]);
            $payment->statusLogs()->create(['from' => null, 'to' => 'requires_currency', 'source' => $channel, 'at' => now()]);
            app(Events::class)->payment($payment, 'payment.created');

            return $payment;
        });

        return empty($input['currency']) ? $payment : $this->selectCurrency($payment, $input['currency'], $channel);
    }

    /**
     * Price shown to the customer before the payment exists. A customer-paid fee is the
     * tax-inclusive fee added to the price (fractions of a yen truncated).
     *
     * @return array{fee_rate:string, tax_rate:string, fee_jpy:int, total_jpy:int}
     */
    public static function quote(int $amount, string $feePayer): array
    {
        $today = now()->toDateString();
        $feeRate = (string) FeeRate::inForceOn($today)->firstOrFail()->rate;
        $taxRate = (string) TaxRate::inForceOn($today)->firstOrFail()->rate;
        $feeJpy = $feePayer === 'customer' ? Tax::inclusive(Tax::of($amount, $feeRate), $taxRate) : 0;

        return ['fee_rate' => $feeRate, 'tax_rate' => $taxRate, 'fee_jpy' => $feeJpy, 'total_jpy' => $amount + $feeJpy];
    }

    /** Markup (percent) protects the merchant against price moves: the customer sends a little more. */
    public static function appliedRate(string $marketRate): BigDecimal
    {
        $markup = BigDecimal::of((string) Setting::get('rate_markup_percent', '0'));

        return BigDecimal::of($marketRate)->multipliedBy(100)->dividedBy($markup->plus(100), 10, RoundingMode::HalfUp);
    }

    /**
     * Amount the customer would send for a total, before the payment exists (no tail, tag or
     * reference yet; the real amount can be a few smallest units higher).
     */
    public static function estimate(int $totalJpy, string $marketRate, int $decimals): string
    {
        return (string) BigDecimal::of($totalJpy)->dividedBy(self::appliedRate($marketRate), $decimals, RoundingMode::Up);
    }

    /** Fixes the currency, rate (15 minutes), amount and identification of the payment. */
    public function selectCurrency(Payment $payment, string $code, string $source): Payment
    {
        $code = strtoupper($code);
        $merchant = $payment->merchant;
        $currency = Currency::where('code', $code)->where('enabled', true)->first();
        if (! $currency || ! in_array($code, $merchant->enabled_currencies ?? [], true)
            || ($currency->restricted && ! in_array($code, (array) $merchant->allowed_currencies, true))) {
            throw new PaymentException('currency_not_available', __(':code はこの加盟店では利用できません。', ['code' => $code]));
        }
        // Test payments never use a real wallet: nothing can be sent to them by mistake.
        $test = ! $payment->livemode;
        $wallet = $test ? null : MerchantWallet::activeFor($merchant->id, $code);
        if (! $test && ! $wallet) {
            throw new PaymentException('wallet_not_registered', __(':code の受取ウォレットが登録されていません。加盟店管理画面で登録してください。', ['code' => $code]));
        }
        $rate = $this->rates->currentOrFetch($code);
        if (! $rate) {
            throw new PaymentException('rate_unavailable', __('為替レートを取得できませんでした。しばらくしてからもう一度お試しください。'), 503);
        }
        $applied = self::appliedRate($rate['rate']);
        $base = BigDecimal::of($payment->total_jpy)->dividedBy($applied, $currency->decimals, RoundingMode::Up);

        return DB::transaction(function () use ($payment, $currency, $wallet, $rate, $applied, $base, $source) {
            // One payment at a time per receiving address picks its identification (serializes tails and tags),
            // across every merchant that registered the same address.
            if ($wallet) {
                MerchantWallet::where('currency', $wallet->currency)->where('address', $wallet->address)->orderBy('id')->lockForUpdate()->get();
            }
            $fresh = Payment::anyMode()->whereKey($payment->id)->lockForUpdate()->first();
            if ($fresh->status !== 'requires_currency' || $fresh->expires_at->isPast()) {
                throw new PaymentException('invalid_state', __('この決済は通貨を選べる状態ではありません。'), 409);
            }
            $id = $wallet ? $this->identification($currency, $wallet, $base) : ['crypto_amount' => (string) $base]
                + ($currency->code === 'SOL' ? ['sol_reference' => Base58::encode(random_bytes(32))] : []);
            $fresh->moveTo('awaiting_payment', $source, [
                'currency' => $currency->code, 'network' => $currency->network,
                'market_rate_jpy' => $rate['rate'], 'rate_jpy' => (string) $applied,
                'rate_locked_until' => now()->addSeconds(self::RATE_LOCK_SECONDS),
                'expires_at' => now()->addSeconds(self::RATE_LOCK_SECONDS),
                'pay_to_address' => $wallet ? $wallet->address : self::TEST_ADDRESS,
                'required_confirmations' => $currency->requiredConfirmations($fresh->mode),
            ] + $id);

            return $fresh;
        });
    }

    public function cancel(Payment $payment, string $source): Payment
    {
        return DB::transaction(function () use ($payment, $source) {
            $fresh = Payment::anyMode()->whereKey($payment->id)->lockForUpdate()->first();
            if (! in_array($fresh->status, Payment::CANCELABLE, true)) {
                throw new PaymentException('invalid_state', match ($fresh->status) {
                    'canceled' => __('この決済はすでに取り消されています。'),
                    'expired', 'failed' => __('この決済はすでに終了しています。'),
                    default => __('送金を検知した後の決済は取り消せません。返金が必要な場合は返金記録を登録してください。'),
                }, 409);
            }
            $fresh->moveTo('canceled', $source);

            return $fresh;
        });
    }

    /** @return array{crypto_amount:string, destination_tag?:int, sol_reference?:string} */
    private function identification(Currency $currency, MerchantWallet $wallet, BigDecimal $base): array
    {
        $open = Payment::where('pay_to_address', $wallet->address)->where('currency', $currency->code)
            ->whereIn('status', Payment::OPEN);

        // SOL: the Solana Pay reference, plus the amount tail below for wallets that send without it.
        $reference = $currency->code === 'SOL' ? Base58::encode(random_bytes(32)) : null;
        // XRP: a unique destination tag, plus the amount tail below, so a transfer sent without the
        // tag (many wallets do not read it from the QR) is still told apart by its exact amount.
        $tag = null;
        if ($currency->code === 'XRP' && ! $wallet->tag_required) {
            // Unique among all payments to this address (any status), the same rule the monitor uses to trust a tag.
            do {
                $tag = random_int(1, 4_294_967_295);
            } while (Payment::anyMode()->where('pay_to_address', $wallet->address)->where('destination_tag', $tag)->exists());
        }

        // Amount tail in the smallest displayed unit: 1–99 units, widened only if all are taken.
        $unit = BigDecimal::ofUnscaledValue(1, $currency->decimals);
        $used = (clone $open)->pluck('crypto_amount')
            ->map(fn ($a) => (string) BigDecimal::of($a)->toScale($currency->decimals, RoundingMode::Down))->flip();
        foreach ([99, 999, 9999] as $max) {
            foreach (collect(range(1, $max))->shuffle() as $k) {
                $amount = $base->plus($unit->multipliedBy($k))->toScale($currency->decimals);
                if (! isset($used[(string) $amount])) {
                    $out = ['crypto_amount' => (string) $amount];
                    if ($tag !== null || $wallet->tag_required) {
                        $out['destination_tag'] = $tag ?? $wallet->destination_tag;
                    }
                    if ($reference !== null) {
                        $out['sol_reference'] = $reference;
                    }

                    return $out;
                }
            }
        }
        throw new PaymentException('too_many_open_payments', __('同じウォレットへの未完了の決済が多すぎます。しばらくしてからお試しください。'), 503);
    }
}
