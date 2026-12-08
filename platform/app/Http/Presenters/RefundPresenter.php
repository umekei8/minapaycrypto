<?php

namespace App\Http\Presenters;

use App\Models\Refund;
use Illuminate\Support\Carbon;

/** The Refund object of the API and webhooks (a record of a refund the merchant made itself). */
class RefundPresenter
{
    public const STATUS = ['pending' => 'pending', 'done' => 'succeeded', 'canceled' => 'canceled'];

    public const METHOD = ['crypto_same' => 'crypto', 'crypto_other' => 'crypto', 'cash' => 'cash', 'bank' => 'bank_transfer', 'other' => 'other'];

    public const REASON = ['customer' => 'requested_by_customer', 'defect' => 'defective', 'overpaid' => 'overpayment',
        'duplicate' => 'duplicate', 'late' => 'late_payment', 'other' => 'other'];

    public static function present(Refund $r): array
    {
        return [
            'id' => $r->public_id,
            'object' => 'refund',
            'payment' => $r->payment?->public_id,
            'status' => self::STATUS[$r->status] ?? $r->status,
            'amount_jpy' => (int) $r->amount_jpy,
            'scope' => $r->scope,
            'method' => self::METHOD[$r->method] ?? $r->method,
            'crypto' => $r->isCrypto() ? [
                'currency' => $r->currency,
                'amount' => $r->crypto_amount !== null ? rtrim(rtrim((string) $r->crypto_amount, '0'), '.') : null,
                'to_address' => $r->to_address, 'tx_hash' => $r->tx_hash,
            ] : null,
            'chain_verification' => $r->isCrypto() && $r->chain_status ? [
                'status' => $r->chain_status, 'checked_at' => self::time($r->chain_checked_at),
            ] : null,
            'reason' => self::REASON[$r->reason] ?? $r->reason,
            'memo' => $r->memo,
            'notify_customer' => (bool) $r->notify_customer,
            'customer_notified_at' => self::time($r->customer_notified_at),
            'metadata' => $r->metadata ?: (object) [],
            'created_by' => $r->api_key_id ? 'api' : 'dashboard',
            'livemode' => (bool) $r->livemode,
            'cancellation_reason' => $r->cancel_reason,
            'refunded_at' => self::time($r->refunded_at),
            'created' => self::time($r->created_at),
            'updated' => self::time($r->updated_at),
        ];
    }

    private static function time(?Carbon $t): ?string
    {
        return $t?->copy()->setTimezone('Asia/Tokyo')->toIso8601String();
    }
}
