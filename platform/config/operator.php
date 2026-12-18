<?php

/*
 * The operating company, as published on its corporate site (https://ganecci.net/company.html).
 * Used in mail footers, terms and as the default invoice issuer.
 */
return [
    'name' => '株式会社GANECCI',
    // The name in English mails. Set OPERATOR_NAME_EN to the company's registered English name once confirmed.
    'name_en' => env('OPERATOR_NAME_EN', 'GANECCI'),
    'postal' => '135-0091',
    'address' => '東京都港区台場2-3-1 トレードピアお台場20階',
    'support_email' => env('SUPPORT_EMAIL', 'support@minapay-crypto.com'),
];
