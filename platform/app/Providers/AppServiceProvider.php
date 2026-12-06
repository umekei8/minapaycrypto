<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Production and staging are HTTPS only: links in e-mails (password reset) must be https too.
        if ($this->app->environment('production', 'staging')) {
            URL::forceScheme('https');
        }
    }
}
