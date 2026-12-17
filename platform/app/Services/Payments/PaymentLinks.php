<?php

namespace App\Services\Payments;

use App\Mail\PaymentLinkMail;
use App\Mail\PaymentReceiptMail;
use App\Models\ApiKey;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\PaymentLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** メールリンク決済: links made by merchants and the payments customers start from them. */
class PaymentLinks
{
    public function __construct(private PaymentService $payments) {}

    /**
     * Test-mode links get a T-… number so the merchant's L-… numbers stay continuous.
     *
     * @param  array<string, mixed>  $data  amount_jpy, title, customer_email, message, reusable, metadata, and expires (a key of EXPIRES) or expires_at
     */
    public function create(Merchant $merchant, array $data, MerchantUser|ApiKey $by, bool $livemode = true): PaymentLink
    {
        $name = trim((string) ($data['customer_name'] ?? '')) ?: null;

        return DB::transaction(function () use ($merchant, $data, $by, $livemode, $name) {
            // Serializes numbering (L-0001 ...) across merchants.
            Merchant::whereKey($merchant->id)->lockForUpdate()->first();

            return PaymentLink::create([
                'number' => $livemode ? PaymentLink::nextNumber() : 'T-'.strtoupper(Str::random(10)),
                'token' => PaymentLink::newToken(), 'merchant_id' => $merchant->id, 'livemode' => $livemode,
                'title' => $data['title'], 'amount_jpy' => $data['amount_jpy'],
                'customer_email' => $data['customer_email'] ?? null, 'locale' => $data['locale'] ?? 'ja',
                'customer_name' => $name, 'honorific' => $name === null ? null : ($data['honorific'] ?? '様'), 'message' => $data['message'] ?? null,
                'metadata' => $data['metadata'] ?? null, 'reusable' => (bool) $data['reusable'],
                'expires_at' => $data['expires_at'] ?? now()->addHours(PaymentLink::EXPIRES[$data['expires']][1]),
                'created_by' => $by instanceof MerchantUser ? $by->id : null, 'api_key_id' => $by instanceof ApiKey ? $by->id : null,
            ]);
        });
    }

    public function send(PaymentLink $link): void
    {
        Mail::to($link->customer_email)->locale($link->locale ?: 'ja')->send(new PaymentLinkMail($link));
        $link->forceFill(['sent_at' => now(), 'send_count' => $link->send_count + 1])->save();
    }

    public function opened(PaymentLink $link): void
    {
        $link->forceFill(['opened_at' => $link->opened_at ?? now(), 'last_opened_at' => now()])->save();
    }

    /**
     * Starts a payment in the chosen currency. A one-time link keeps a single payment
     * waiting for money: opening it again returns that payment instead of a new one.
     */
    public function start(PaymentLink $link, string $currency): Payment
    {
        return DB::transaction(function () use ($link, $currency) {
            $link = PaymentLink::anyMode()->whereKey($link->id)->lockForUpdate()->first();
            if (! $link->acceptsPayments()) {
                throw new PaymentException('link_unavailable', __('このリンクではお支払いいただけません。'), 409);
            }
            if (! $link->reusable) {
                $waiting = $link->payments()->where('status', 'awaiting_payment')->where('expires_at', '>', now())->latest('id')->first();
                if ($waiting) {
                    return $waiting;
                }
            }

            return $this->payments->create($link->merchant, [
                'amount_jpy' => $link->amount_jpy, 'currency' => $currency, 'description' => $link->title,
                'customer_email' => $link->customer_email, 'locale' => $link->locale, 'payment_link_id' => $link->id, 'livemode' => (bool) $link->livemode,
            ], 'link');
        });
    }

    /** Receipt to the customer's address, once per payment. Failures never stop the caller. */
    public function sendReceipt(Payment $payment): void
    {
        if (! $payment->customer_email || $payment->receipt_sent_at || ! in_array($payment->status, PaymentLink::COMPLETED, true)) {
            return;
        }
        try {
            Mail::to($payment->customer_email)->locale($payment->locale ?? 'ja')->send(new PaymentReceiptMail($payment));
            $payment->forceFill(['receipt_sent_at' => now()])->save();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
