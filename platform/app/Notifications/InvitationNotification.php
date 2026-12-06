<?php

namespace App\Notifications;

use App\Support\Portal;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Set your password" mail for a newly created account. */
class InvitationNotification extends Notification
{
    public function __construct(public Portal $portal, public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = $this->portal->route('password.reset', ['token' => $this->token, 'email' => $notifiable->email, 'invite' => 1]);

        return (new MailMessage)
            ->subject('【みなペイ Crypto】'.$this->portal->label().'のアカウントを作成しました')
            ->greeting($notifiable->name.' 様')
            ->line($this->portal->label().'のアカウントを作成しました。下のボタンからパスワードを設定してください。')
            ->action('パスワードを設定する', $url)
            ->line('このリンクの有効期限は72時間です。期限が過ぎた場合は、管理者に再送を依頼してください。')
            ->line('ログイン時は、パスワードのあとにメールで届く確認コードを入力します。')
            ->salutation('みなペイ Crypto');
    }
}
