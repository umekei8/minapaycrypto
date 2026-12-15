<?php

declare(strict_types=1);

namespace MinaPay;

/**
 * Verifies a webhook and returns the event.
 *
 *   $event = \MinaPay\Webhook::constructEvent(file_get_contents('php://input'),
 *       $_SERVER['HTTP_MINAPAY_SIGNATURE'] ?? '', getenv('MINAPAY_WEBHOOK_SECRET'));
 *   if ($event['type'] === 'payment.confirmed') { … }
 *
 * The header is "t=<unix time>,v1=<hex>[,v1=<hex>]" (two v1 while a rotated secret is still valid);
 * v1 = HMAC-SHA256 of "<t>.<raw body>" with the endpoint's whsec_… secret.
 */
final class Webhook
{
    public const TOLERANCE = 300;

    /** @throws SignatureException */
    public static function constructEvent(string $payload, string $header, string $secret, int $tolerance = self::TOLERANCE, ?int $now = null): array
    {
        self::verify($payload, $header, $secret, $tolerance, $now);
        $event = json_decode($payload, true);
        if (! is_array($event) || ($event['object'] ?? null) !== 'event') {
            throw new SignatureException('The webhook body is not an event.');
        }

        return $event;
    }

    /** @throws SignatureException */
    public static function verify(string $payload, string $header, string $secret, int $tolerance = self::TOLERANCE, ?int $now = null): void
    {
        $t = null;
        $sigs = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't' && ctype_digit($v)) {
                $t = (int) $v;
            } elseif ($k === 'v1') {
                $sigs[] = $v;
            }
        }
        if ($t === null || ! $sigs) {
            throw new SignatureException('MinaPay-Signature header is missing or malformed.');
        }
        if ($tolerance > 0 && abs(($now ?? time()) - $t) > $tolerance) {
            throw new SignatureException('The webhook is too old (timestamp outside the tolerance).');
        }
        $expected = hash_hmac('sha256', $t.'.'.$payload, $secret);
        foreach ($sigs as $sig) {
            if (hash_equals($expected, $sig)) {
                return;
            }
        }
        throw new SignatureException('No signature matches the secret.');
    }
}
