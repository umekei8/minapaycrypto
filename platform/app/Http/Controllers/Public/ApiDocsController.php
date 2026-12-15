<?php

namespace App\Http\Controllers\Public;

use App\Http\Api\OpenApiSpec;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/** Public reference of the merchant API v1. Every page describes what the API actually does. */
class ApiDocsController extends Controller
{
    public const PAGES = [
        'overview' => 'API 概要',
        'auth' => '認証・共通仕様',
        'errors' => 'エラー',
        'payments' => '決済 Payment',
        'refunds' => '返金記録 Refund',
        'links' => '決済リンク・請求書',
        'rates' => 'レート・見積もり・集計・イベント',
        'webhooks' => 'Webhook',
        'sandbox' => 'テストモード',
    ];

    /** The same API as an OpenAPI 3.1 document, for code generators, Postman and the SDKs. */
    public function openapi(): JsonResponse
    {
        return response()->json(OpenApiSpec::build(self::base()), 200, ['Access-Control-Allow-Origin' => '*'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /** The real base URL: the API host in production, /api on a shared host (paths start with /v1). */
    public static function base(): string
    {
        return preg_replace('#/v1/rates$#', '', route('api.v1.rates'));
    }

    public function show(string $page = 'overview'): View
    {
        abort_unless(isset(self::PAGES[$page]), 404);

        return view('docs.api.show', [
            'page' => $page, 'pages' => self::PAGES,
            // The real base URL: the API host in production, /api/v1 on a shared host.
            'base' => preg_replace('#/rates$#', '', route('api.v1.rates')),
        ]);
    }
}
