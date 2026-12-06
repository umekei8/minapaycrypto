<?php

namespace App\Notifications;

use App\Support\Portal;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    public function __construct(public Portal $portal, public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = $this->portal->route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);

        return (new MailMessage)
            ->subject('【みなペイ Crypto】パスワード再設定のご案内')
            ->greeting($notifiable->name.' 様')
            ->line($this->portal->label().'のパスワード再設定の申請を受け付けました。')
            ->action('パスワードを再設定する', $url)
            ->line('このリンクの有効期限は60分です。')
            ->line('お心当たりがない場合は、このメールを破棄してください。パスワードは変更されません。')
            ->salutation('みなペイ Crypto');
    }
}
