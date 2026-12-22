<?php

/*
 * Where each portal is served.
 * Production: one sub-domain per portal, served at the root of that host
 *   (ADMIN_DOMAIN=admin.minapay-crypto.com, MERCHANT_DOMAIN=merchant.minapay-crypto.com, ...).
 * Staging / local: domain left empty, so every portal lives under a path
 *   on one host (staging.minapay-crypto.com/admin, /merchant, /agent).
 */
return [
    'domains' => [
        'admin' => env('ADMIN_DOMAIN'),
        'merchant' => env('MERCHANT_DOMAIN'),
        'agent' => env('AGENT_DOMAIN'),
        'api' => env('API_DOMAIN'),
        'pay' => env('PAY_DOMAIN'),          // customer payment pages; the merchant host when empty          // terminal API (and later the public API)
    ],
    // The corporate site, whose contact forms post to /inquiry (CORS and the way back without script).
    'site_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('SITE_ORIGINS', 'https://www.minapay-crypto.com,https://minapay-crypto.com'))))),
];
