<?php

/*
 * The operating company, as published on its corporate site (https://ganecci.net/company.html).
 * Used in mail footers, terms and as the default invoice issuer.
 */
return [
    // Official name (owner, 2026-12-23), as in the terms.
    'name' => 'GANECCI株式会社',
    // The name in English mails. Set OPERATOR_NAME_EN to the company's registered English name once confirmed.
    'name_en' => env('OPERATOR_NAME_EN', 'GANECCI'),
    'postal' => '135-0091',
    'address' => '東京都港区台場2-3-1 トレードピアお台場20階',
    'support_email' => env('SUPPORT_EMAIL', 'support@minapay-crypto.com'),
    // Where each new business card order (名刺発注 by agents) is notified, as given by the owner (2026-12).
    'business_card_order_email' => env('BUSINESS_CARD_ORDER_EMAIL', 'card@minapay-crypto.com'),
    // Where the operator is told that a paid terminal order was canceled and must be refunded (business card
    // orders use business_card_order_email). Defaults to the support address.
    'refund_notice_email' => env('REFUND_NOTICE_EMAIL', env('SUPPORT_EMAIL', 'support@minapay-crypto.com')),
    // The account customers of the operator (agents, merchants) pay into, as given by the owner (2026-12).
    // `text` seeds the invoice issuer's 振込先 when empty; the codes check that an imported 全銀協 statement is this account's.
    'receiving_account' => [
        'bank_code' => '0005', 'bank_name' => '三菱UFJ銀行', 'branch_code' => '652', 'branch_name' => '福岡支店',
        'type' => '普通', 'number' => '3148196', 'holder' => 'カ）ガネツチ',
        'text' => "三菱UFJ銀行（0005） 福岡支店（652）\n普通 3148196\n口座名義：カ）ガネツチ",
    ],
];
