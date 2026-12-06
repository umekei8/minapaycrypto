<?php

namespace App\Services\Auth;

use App\Notifications\InvitationNotification;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** New accounts get an unusable random password and a link to set their own. */
class Invitations
{
    public static function randomPassword(): string
    {
        return Str::password(40);
    }

    public function send(User $user): void
    {
        $portal = $user->portal();
        $token = Password::broker($portal->passwordBroker(true))->createToken($user);
        $user->notify(new InvitationNotification($portal, $token));
    }
}
