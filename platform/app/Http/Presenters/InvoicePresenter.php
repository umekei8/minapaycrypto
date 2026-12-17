<?php

namespace App\Http\Presenters;

use App\Models\MerchantInvoice;
use App\Models\PaymentLink;
use Illuminate\Support\Carbon;

/** The Invoice object of webhooks: draft → open (sent) → paid / void. */
class InvoicePresenter
{
    public static function present(MerchantInvoice $i): array
    {
        $state = $i->status();
        $paid = $i->payments()->whereIn('status', PaymentLink::COMPLETED)->orderBy('id')->first();

        return [
            'id' => $i->public_id,
            'object' => 'invoice',
            'number' => $i->number,
            'status' => self::status($i, $state),
            'past_due' => $state === 'overdue',
            'title' => $i->title,
            'customer' => ['name' => $i->customer_name, 'honorific' => $i->honorific, 'contact' => $i->customer_contact, 'email' => $i->customer_email, 'address' => $i->customer_address, 'locale' => $i->locale ?: 'ja'],
            'lines' => collect($i->lines)->map(fn ($l) => [
                'description' => $l['description'], 'quantity' => (int) $l['quantity'],
                'unit_amount_jpy' => (int) $l['unit_price'], 'tax_rate' => (string) $l['tax_rate'],
            ])->values()->all(),
            'prices_include_tax' => $i->price_mode === 'incl',
            'subtotal_jpy' => (int) $i->subtotal_jpy,
            'tax' => collect($i->tax ?? [])->map(fn ($t, $rate) => ['rate' => (string) $rate, 'base_jpy' => (int) $t['base'], 'tax_jpy' => (int) $t['tax']])->values()->all(),
            'total_jpy' => (int) $i->total_jpy,
            'issued_on' => $i->issued_on?->toDateString(),
            'due_date' => $i->due_on?->toDateString(),
            'hosted_invoice_url' => $state === 'void' ? null : $i->url(),
            'payment' => $paid?->public_id,
            'notes' => $i->notes,
            'registration_number' => $i->registration_number,
            'metadata' => $i->metadata ?: (object) [],
            'livemode' => (bool) ($i->livemode ?? true),
            'sent_at' => self::time($i->sent_at),
            'voided_at' => self::time($i->voided_at),
            'created' => self::time($i->created_at),
        ];
    }

    /** draft / open / paid / void */
    public static function status(MerchantInvoice $i, ?string $state = null): string
    {
        $state ??= $i->status();

        return in_array($state, ['draft', 'paid', 'void'], true) ? $state : 'open';
    }

    private static function time(?Carbon $t): ?string
    {
        return $t?->copy()->setTimezone('Asia/Tokyo')->toIso8601String();
    }
}
