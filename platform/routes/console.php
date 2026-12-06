<?php

use App\Models\LoginChallenge;
use App\Models\TrustedBrowser;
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
