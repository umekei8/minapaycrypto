<?php

namespace App\Notifications;

use App\Mail\PasswordLinkMail;
use App\Support\Portal;
use Illuminate\Notifications\Notification;

/** "Set your password" mail for a newly created account. */
class InvitationNotification extends Notification
{
    public function __construct(public Portal $portal, public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): PasswordLinkMail
    {
        $url = $this->portal->route('password.reset', ['token' => $this->token, 'email' => $notifiable->email, 'invite' => 1]);

        return (new PasswordLinkMail($this->portal, $notifiable->name, $url, true, intdiv((int) config('auth.passwords.'.$this->portal->passwordBroker(true).'.expire'), 60)))->to($notifiable->email);
    }
}
