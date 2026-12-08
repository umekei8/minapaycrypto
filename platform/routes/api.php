<?php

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
        Route::post('payments', [T::class, 'store'])->name('payments.store');
        Route::get('payments', [T::class, 'index'])->name('payments.index');
        Route::get('payments/{id}', [T::class, 'show'])->name('payments.show');
        Route::post('payments/{id}/cancel', [T::class, 'cancel'])->name('payments.cancel');
        Route::post('heartbeat', [T::class, 'heartbeat'])->name('heartbeat');
        Route::post('logout', [T::class, 'logout'])->name('logout');
    });
});
