<?php

use App\Http\Controllers\Api\V1Controller as V1;
use App\Http\Controllers\Api\V1InvoicesController as V1Invoices;
use App\Http\Controllers\Api\V1PaymentLinksController as V1Links;
use App\Http\Controllers\Api\V1RefundsController as V1Refunds;
use App\Http\Controllers\Api\V1ToolsController as V1Tools;
use App\Http\Controllers\Api\V1WebhookEndpointsController as V1Webhooks;
use App\Http\Controllers\Terminal\TerminalApiController as T;
use Illuminate\Support\Facades\Route;

/*
 * Terminal API. Production: https://api.minapay-crypto.com/terminal/v1/…
 * Without API_DOMAIN (staging, local): /api/terminal/v1/… on the same host.
 */
$group = Route::prefix((config('portals.domains.api') ? '' : 'api/').'terminal/v1')->name('terminal.');
if ($domain = config('portals.domains.api')) {
    $group->domain($domain);
}
$group->group(function () {
    Route::post('activate', [T::class, 'activate'])->middleware('throttle:5,1,terminal-activate')->name('activate');
    Route::middleware(['terminal', 'throttle:120,1,terminal-api'])->group(function () {
        Route::get('config', [T::class, 'config'])->name('config');
        Route::get('rates', [T::class, 'rates'])->name('rates');
        Route::get('quote', [T::class, 'quote'])->name('quote');
        Route::post('payments', [T::class, 'store'])->name('payments.store');
        Route::get('payments', [T::class, 'index'])->name('payments.index');
        Route::get('payments/{id}', [T::class, 'show'])->name('payments.show');
        Route::post('payments/{id}/cancel', [T::class, 'cancel'])->name('payments.cancel');
        Route::post('heartbeat', [T::class, 'heartbeat'])->name('heartbeat');
        Route::get('app-update', [T::class, 'appUpdate'])->name('app-update');
        Route::get('app-update/{code}/apk', [T::class, 'appDownload'])->where('code', '[0-9]{1,9}')->name('app-update.apk');
        Route::post('logout', [T::class, 'logout'])->name('logout');
    });
});

/*
 * Merchant API (secret key). Production: https://api.minapay-crypto.com/v1/…
 * Without API_DOMAIN (staging, local): /api/v1/… on the same host.
 */
$v1 = Route::prefix((config('portals.domains.api') ? '' : 'api/').'v1')->name('api.v1.')->middleware('api.key');
if ($domain = config('portals.domains.api')) {
    $v1->domain($domain);
}
$v1->group(function () {
    Route::post('payments', [V1::class, 'createPayment'])->name('payments.store');
    Route::get('payments', [V1::class, 'payments'])->name('payments.index');
    Route::get('payments/{id}', [V1::class, 'payment'])->name('payments.show');
    Route::post('payments/{id}', [V1Tools::class, 'update'])->name('payments.update');
    Route::get('payments/{id}/qr', [V1Tools::class, 'qr'])->name('payments.qr');
    Route::get('quote', [V1Tools::class, 'quote'])->name('quote');
    Route::get('reports/summary', [V1Tools::class, 'summary'])->name('reports.summary');
    Route::get('webhook_endpoints/{id}/deliveries', [V1Tools::class, 'deliveries'])->name('webhook_endpoints.deliveries');
    Route::post('events/{id}/redeliver', [V1Tools::class, 'redeliver'])->name('events.redeliver');
    Route::post('payments/{id}/cancel', [V1::class, 'cancelPayment'])->name('payments.cancel');
    Route::get('rates', [V1::class, 'rates'])->name('rates');
    Route::get('account', [V1::class, 'account'])->name('account');
    Route::post('payments/{id}/refunds', [V1Refunds::class, 'store'])->name('refunds.store');
    Route::get('payments/{id}/refunds', [V1Refunds::class, 'index'])->name('payments.refunds');
    Route::get('refunds', [V1Refunds::class, 'index'])->name('refunds.index');
    Route::get('refunds/{id}', [V1Refunds::class, 'show'])->name('refunds.show');
    Route::post('refunds/{id}', [V1Refunds::class, 'update'])->name('refunds.update');
    Route::post('refunds/{id}/cancel', [V1Refunds::class, 'cancel'])->name('refunds.cancel');
    Route::post('payment_links', [V1Links::class, 'store'])->name('payment_links.store');
    Route::get('payment_links', [V1Links::class, 'index'])->name('payment_links.index');
    Route::get('payment_links/{id}', [V1Links::class, 'show'])->name('payment_links.show');
    Route::post('payment_links/{id}/deactivate', [V1Links::class, 'deactivate'])->name('payment_links.deactivate');
    Route::post('invoices', [V1Invoices::class, 'store'])->name('invoices.store');
    Route::get('invoices', [V1Invoices::class, 'index'])->name('invoices.index');
    Route::get('invoices/{id}', [V1Invoices::class, 'show'])->name('invoices.show');
    Route::post('invoices/{id}', [V1Invoices::class, 'update'])->name('invoices.update');
    Route::delete('invoices/{id}', [V1Invoices::class, 'destroy'])->name('invoices.destroy');
    Route::post('invoices/{id}/finalize', [V1Invoices::class, 'finalize'])->name('invoices.finalize');
    Route::post('invoices/{id}/send', [V1Invoices::class, 'send'])->name('invoices.send');
    Route::post('invoices/{id}/void', [V1Invoices::class, 'void'])->name('invoices.void');
    Route::post('webhook_endpoints', [V1Webhooks::class, 'store'])->name('webhook_endpoints.store');
    Route::get('webhook_endpoints', [V1Webhooks::class, 'index'])->name('webhook_endpoints.index');
    Route::get('webhook_endpoints/{id}', [V1Webhooks::class, 'show'])->name('webhook_endpoints.show');
    Route::post('webhook_endpoints/{id}', [V1Webhooks::class, 'update'])->name('webhook_endpoints.update');
    Route::post('webhook_endpoints/{id}/rotate_secret', [V1Webhooks::class, 'rotate'])->name('webhook_endpoints.rotate');
    Route::delete('webhook_endpoints/{id}', [V1Webhooks::class, 'destroy'])->name('webhook_endpoints.destroy');
    Route::get('events', [V1::class, 'events'])->name('events.index');
    Route::get('events/{id}', [V1::class, 'event'])->name('events.show');
    Route::post('test/payments/{id}/{action}', [V1::class, 'testPayment'])->whereIn('action', ['detect', 'confirm', 'expire', 'delay', 'fail'])->name('test.payments');
});
