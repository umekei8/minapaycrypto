<?php

namespace App\Notifications;

use App\Mail\PasswordLinkMail;
use App\Models\AgentUser;
use App\Models\MerchantUser;
use App\Services\Merchants\OnlineFees;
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

        return (new PasswordLinkMail($this->portal, $notifiable->name, $url, true, intdiv((int) config('auth.passwords.'.$this->portal->passwordBroker(true).'.expire'), 60), $this->details($notifiable)))->to($notifiable->email);
    }

    /** Merchants and agents may log in with their code, so the mail tells it. */
    private function details(object $notifiable): array
    {
        $code = match (true) {
            $notifiable instanceof MerchantUser => ['加盟店コード', $notifiable->merchant?->code],
            $notifiable instanceof AgentUser => ['代理店コード', $notifiable->agent?->code],
            default => null,
        };

        // An approved オンラインのみ merchant: the initial fee invoice comes in its own mail; live payments follow the payment.
        $fee = $notifiable instanceof MerchantUser && $notifiable->merchant?->liveBlocked()
            ? ['オンライン初期費用' => OnlineFees::priceTexts()[0].'（税込）の請求書を別のメールでお送りします。ご入金の確認後に本番の決済をご利用いただけます（テストモードはすぐにご利用いただけます）。'] : [];

        return array_filter([
            ...($code && $code[1] ? [$code[0] => $code[1]] : []),
            'ログインURL' => $this->portal->route('login'),
            'ログインID' => $notifiable->email,
            ...$fee,
        ]);
    }
}
