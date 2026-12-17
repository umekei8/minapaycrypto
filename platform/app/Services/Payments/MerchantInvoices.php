<?php

namespace App\Services\Payments;

use App\Mail\MerchantInvoiceMail;
use App\Models\ApiKey;
use App\Models\Merchant;
use App\Models\MerchantInvoice;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Services\Webhooks\Events;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** 請求書決済: drafts, issuing (number + public URL + mail) and the payments customers start. */
class MerchantInvoices
{
    public function __construct(private PaymentService $payments) {}

    /** @param array<string, mixed> $data validated form input (lines already cleaned) */
    public function save(Merchant $merchant, array $data, MerchantUser|ApiKey $by, ?MerchantInvoice $invoice = null, bool $livemode = true): MerchantInvoice
    {
        $values = [
            'customer_name' => $data['customer_name'], 'honorific' => $data['honorific'],
            'customer_contact' => $data['customer_contact'] ?? null, 'customer_email' => $data['customer_email'],
            'customer_address' => $data['customer_address'] ?? null, 'title' => $data['title'],
            'issued_on' => $data['issued_on'] ?? null, 'due_on' => $data['due_on'],
            'registration_number' => $data['registration_number'] ?? null, 'notes' => $data['notes'] ?? null,
            'price_mode' => $data['price_mode'], 'lines' => $data['lines'],
            ...(array_key_exists('metadata', $data) ? ['metadata' => $data['metadata']] : []),
            ...(array_key_exists('locale', $data) ? ['locale' => $data['locale']] : []),
            ...MerchantInvoice::totals($data['lines'], $data['price_mode']),
        ];
        if ($invoice) {
            $invoice->update($values);

            return $invoice;
        }

        return MerchantInvoice::create(['merchant_id' => $merchant->id, 'livemode' => $livemode,
            'created_by' => $by instanceof MerchantUser ? $by->id : null, 'api_key_id' => $by instanceof ApiKey ? $by->id : null, ...$values]);
    }

    /** Draft -> issued: numbered and given its public URL, then (unless $send is false) mailed to the customer. */
    public function issue(MerchantInvoice $invoice, bool $send = true): MerchantInvoice
    {
        $invoice = DB::transaction(function () use ($invoice) {
            // Serializes numbering within the merchant.
            Merchant::whereKey($invoice->merchant_id)->lockForUpdate()->first();
            $invoice = MerchantInvoice::anyMode()->whereKey($invoice->id)->lockForUpdate()->first();
            abort_if($invoice->issued_at !== null, 409);
            $invoice->forceFill([
                // Test invoices get TEST-… numbers, so the merchant's MP-INV-… sequence stays continuous.
                'number' => $invoice->livemode ? MerchantInvoice::nextNumber($invoice->merchant_id) : 'TEST-'.strtoupper(Str::random(8)), 'token' => MerchantInvoice::newToken(),
                'issued_on' => $invoice->issued_on ?? today(), 'issued_at' => now(),
            ])->save();

            return $invoice;
        });
        if ($send) {
            $this->send($invoice);
        }

        return $invoice;
    }

    public function send(MerchantInvoice $invoice): void
    {
        if ($invoice->livemode) {   // test invoices never e-mail anyone
            Mail::to($invoice->customer_email)->locale($invoice->locale ?: 'ja')->send(new MerchantInvoiceMail($invoice));
        }
        $invoice->forceFill(['sent_at' => now(), 'send_count' => $invoice->send_count + 1])->save();
        app(Events::class)->invoice($invoice, 'invoice.sent');
    }

    public function opened(MerchantInvoice $invoice): void
    {
        $invoice->forceFill(['opened_at' => $invoice->opened_at ?? now(), 'last_opened_at' => now()])->save();
    }

    /** Copy as a new draft (dates cleared). */
    public function duplicate(MerchantInvoice $invoice, MerchantUser $by): MerchantInvoice
    {
        return MerchantInvoice::create([
            ...$invoice->only(['merchant_id', 'customer_name', 'honorific', 'customer_contact', 'customer_email', 'locale', 'customer_address',
                'title', 'registration_number', 'notes', 'price_mode', 'lines', 'tax', 'subtotal_jpy', 'total_jpy']),
            'due_on' => today()->addDays(max(1, $invoice->issued_on ? (int) $invoice->issued_on->diffInDays($invoice->due_on) : 14)),
            'created_by' => $by->id,
        ]);
    }

    /** One payment waiting for money at a time: opening the invoice again returns it. */
    public function start(MerchantInvoice $invoice, string $currency): Payment
    {
        return DB::transaction(function () use ($invoice, $currency) {
            $invoice = MerchantInvoice::anyMode()->whereKey($invoice->id)->lockForUpdate()->first();
            if (! $invoice->acceptsPayments()) {
                throw new PaymentException('invoice_unavailable', __('この請求書ではお支払いいただけません。'), 409);
            }
            $waiting = $invoice->payments()->where('status', 'awaiting_payment')->where('expires_at', '>', now())->latest('id')->first();
            if ($waiting) {
                return $waiting;
            }

            return $this->payments->create($invoice->merchant, [
                'amount_jpy' => $invoice->total_jpy, 'currency' => $currency,
                'description' => $invoice->title.'（'.$invoice->number.'）', 'order_id' => $invoice->number,
                'customer_email' => $invoice->customer_email, 'merchant_invoice_id' => $invoice->id, 'livemode' => (bool) $invoice->livemode,
            ], 'invoice');
        });
    }
}
