<?php

namespace App\Notifications;

use App\Mail\PasswordLinkMail;
use App\Support\Portal;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    public function __construct(public Portal $portal, public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): PasswordLinkMail
    {
        $url = $this->portal->route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);

        return (new PasswordLinkMail($this->portal, $notifiable->name, $url, false, (int) config('auth.passwords.'.$this->portal->passwordBroker().'.expire')))->to($notifiable->email);
    }
}
