<?php

namespace App\Providers;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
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
        // Staging sends real e-mails: mark every subject so they are not taken for production ones.
        if ($this->app->environment('staging')) {
            Event::listen(MessageSending::class, function (MessageSending $e) {
                $e->message->subject('【検証環境】'.$e->message->getSubject());
            });
        }
    }
}
