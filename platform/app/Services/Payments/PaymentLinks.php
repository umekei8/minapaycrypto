<?php

namespace App\Services\Payments;

use App\Mail\PaymentLinkMail;
use App\Mail\PaymentReceiptMail;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\PaymentLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** メールリンク決済: links made by merchants and the payments customers start from them. */
class PaymentLinks
{
    public function __construct(private PaymentService $payments) {}

    /** @param array{amount_jpy:int, title:string, customer_email:?string, message:?string, expires:string, reusable:bool} $data */
    public function create(Merchant $merchant, array $data, MerchantUser $by): PaymentLink
    {
        return DB::transaction(function () use ($merchant, $data, $by) {
            // Serializes numbering (L-0001 ...) across merchants.
            Merchant::whereKey($merchant->id)->lockForUpdate()->first();

            return PaymentLink::create([
                'number' => PaymentLink::nextNumber(), 'token' => PaymentLink::newToken(), 'merchant_id' => $merchant->id,
                'title' => $data['title'], 'amount_jpy' => $data['amount_jpy'],
                'customer_email' => $data['customer_email'] ?? null, 'message' => $data['message'] ?? null,
                'reusable' => (bool) $data['reusable'],
                'expires_at' => now()->addHours(PaymentLink::EXPIRES[$data['expires']][1]),
                'created_by' => $by->id,
            ]);
        });
    }

    public function send(PaymentLink $link): void
    {
        Mail::to($link->customer_email)->send(new PaymentLinkMail($link));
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
            $link = PaymentLink::whereKey($link->id)->lockForUpdate()->first();
            if (! $link->acceptsPayments()) {
                throw new PaymentException('link_unavailable', 'このリンクではお支払いいただけません。', 409);
            }
            if (! $link->reusable) {
                $waiting = $link->payments()->where('status', 'awaiting_payment')->where('expires_at', '>', now())->latest('id')->first();
                if ($waiting) {
                    return $waiting;
                }
            }

            return $this->payments->create($link->merchant, [
                'amount_jpy' => $link->amount_jpy, 'currency' => $currency, 'description' => $link->title,
                'customer_email' => $link->customer_email, 'payment_link_id' => $link->id,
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
            Mail::to($payment->customer_email)->send(new PaymentReceiptMail($payment));
            $payment->forceFill(['receipt_sent_at' => now()])->save();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
