<?php

use App\Models\LoginChallenge;
use App\Models\Payment;
use App\Models\RateSnapshot;
use App\Models\TrustedBrowser;
use App\Services\Rates\RateService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Housekeeping for the login flow: used/expired e-mail codes and expired trusted browsers.
Schedule::call(function () {
    LoginChallenge::where('expires_at', '<', now()->subDay())->delete();
    TrustedBrowser::where('expires_at', '<', now())->delete();
})->daily()->name('auth-housekeeping')->withoutOverlapping();

// Exchange rates from the public sources (config/rates.php); old snapshots are pruned daily.
Artisan::command('mp:rates', function (RateService $rates) {
    $this->info($rates->refresh().' rates stored.');
})->purpose('Fetch exchange rates now');
Schedule::command('mp:rates')->everyMinute()->name('rates')->withoutOverlapping();
Schedule::call(fn () => RateSnapshot::where('fetched_at', '<', now()->subDays(7))->delete())
    ->daily()->name('rates-housekeeping');

// Payments whose currency was never chosen have no address yet, so they simply expire.
// (Payments waiting for money are expired by the chain monitor, which checks the chain first.)
Schedule::call(function () {
    Payment::where('status', 'requires_currency')->where('expires_at', '<', now())->get()
        ->each(fn (Payment $p) => $p->moveTo('expired', 'cron'));
})->everyMinute()->name('payments-expire-unselected')->withoutOverlapping();

// Deploy check: which sources answered (no amounts printed).
Artisan::command('mp:rates-check', function (RateService $rates) {
    $rates->refresh();
    foreach (['BTC', 'ETH', 'SOL', 'XRP', 'JPYC'] as $c) {
        $r = $rates->current($c);
        $this->line(sprintf('  %-5s %s', $c, $r ? implode(', ', $r['sources']) : 'NO RATE'));
    }
})->purpose('Fetch rates once and list the sources that answered');
