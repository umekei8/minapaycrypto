<?php

namespace App\Http\Middleware;

use App\Support\Input;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Normalizes form fields typed on Japanese phone keyboards before any controller validates them
 * (full-width digits and letters, "ー" for "-", "１，０００円", spaces from autocomplete).
 *
 * Fields are picked by name: every form in the portals and on the public pages uses the same names for the
 * same kind of value, so a new form with a "phone" or "amount_jpy" field is covered without extra code.
 * Names that mean different things on different screens ("address" is a street address or a wallet
 * address) are not listed here; the controllers that need them call App\Support\Input themselves.
 * Passwords and Japanese text are never touched. Only the posted body is changed, not the query string.
 */
class NormalizeInput
{
    /** Field name (dot notation, "*" for list items) => Input method. */
    public const FIELDS = [
        // e-mail
        'email' => 'email', 'customer_email' => 'email', 'card_email' => 'email', 'notify_email' => 'email',
        // phone and postal code
        'phone' => 'phone', 'ship_phone' => 'phone',
        'postal_code' => 'postal', 'postal' => 'postal', 'ship_postal' => 'postal', 'card_postal' => 'postal',
        // URLs
        'website' => 'website', 'url' => 'url', 'return_url' => 'url',
        // numbers where only the digits count
        'bank_code' => 'digits', 'branch_code' => 'digits', 'bank_number' => 'digits', 'requester_code' => 'digits', 'destination_tag' => 'digits',
        // registration numbers and codes
        'invoice_registration_number' => 'registrationNumber', 'registration_number' => 'registrationNumber',
        'agent_code' => 'partnerCode', 'referrer_code' => 'partnerCode', 'merchant_code' => 'partnerCode',
        'code' => 'code', 'tracking_no' => 'code', 'serial' => 'code', 'version_name' => 'code',
        'to_address' => 'token', 'tx_hash' => 'token',
        // bank account holder (口座名義)
        'bank_holder' => 'bankHolder',
        // whole numbers: yen amounts and counts
        'amount_jpy' => 'integer', 'quantity' => 'integer', 'terminal_count' => 'integer', 'version_code' => 'integer',
        'lines.*.quantity' => 'integer', 'lines.*.unit_price' => 'integer',
        'amount' => 'integer', 'join_fee' => 'integer', 'monthly_fee' => 'integer', 'terminal_reward' => 'integer',
        'min_payout' => 'integer', 'ship.*' => 'integer', 'tiers.*.nth' => 'integer',
        // decimals: crypto amounts, percentages, coordinates
        'crypto_amount' => 'decimal', 'latitude' => 'coordinate', 'longitude' => 'coordinate',
        'percent' => 'decimal', 'continuing_percent' => 'decimal', 'referral_percent' => 'decimal', 'tiers.*.percent' => 'decimal',
        'rate_markup_percent' => 'decimal', 'rate_max_spread_percent' => 'decimal',
        // free lists parsed by the controller (one IP address per line)
        'ips' => 'asciiList',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD') && $request->request->count() > 0) {
            $request->request->replace(self::normalize($request->request->all()));
        }

        return $next($request);
    }

    /** @param  array<string, mixed>  $input */
    public static function normalize(array $input): array
    {
        foreach (Arr::dot($input) as $key => $value) {
            if (! is_string($value)) {
                continue;
            }
            foreach (self::FIELDS as $pattern => $method) {
                if ($key === $pattern || (str_contains($pattern, '*') && Str::is($pattern, (string) $key))) {
                    $v = Input::{$method}($value);
                    Arr::set($input, (string) $key, $v === '' ? null : $v);
                    break;
                }
            }
        }

        return $input;
    }
}
