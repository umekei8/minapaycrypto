<?php

namespace App\Providers;

use App\Models\MailLog;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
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
        // Send history (システム管理 → メール送信履歴). Listeners return nothing: a value would stop the mail.
        Event::listen(MessageSending::class, function (MessageSending $e): void {
            MailLog::starting($e->message, $e->data);
        });
        Event::listen(MessageSent::class, function (MessageSent $e): void {
            MailLog::sent($e->sent);
        });
        // Staging sends real e-mails: mark every subject so they are not taken for production ones.
        if ($this->app->environment('staging')) {
            Event::listen(MessageSending::class, function (MessageSending $e) {
                $e->message->subject('【検証環境】'.$e->message->getSubject());
            });
        }
    }
}
