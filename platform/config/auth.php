<?php

use App\Models\AdminUser;
use App\Models\AgentUser;
use App\Models\MerchantUser;

/*
 * One session guard per portal. Each portal has its own user table, so an
 * admin session can never be used on the merchant portal and vice versa.
 */
return [

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'merchant'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'merchant_users'),
    ],

    'guards' => [
        'admin' => ['driver' => 'session', 'provider' => 'admin_users'],
        'merchant' => ['driver' => 'session', 'provider' => 'merchant_users'],
        'agent' => ['driver' => 'session', 'provider' => 'agent_users'],
    ],

    'providers' => [
        'admin_users' => ['driver' => 'eloquent', 'model' => AdminUser::class],
        'merchant_users' => ['driver' => 'eloquent', 'model' => MerchantUser::class],
        'agent_users' => ['driver' => 'eloquent', 'model' => AgentUser::class],
    ],

    'passwords' => [
        'admin_users' => ['provider' => 'admin_users', 'table' => 'admin_password_reset_tokens', 'expire' => 60, 'throttle' => 60],
        'merchant_users' => ['provider' => 'merchant_users', 'table' => 'merchant_password_reset_tokens', 'expire' => 60, 'throttle' => 60],
        'agent_users' => ['provider' => 'agent_users', 'table' => 'agent_password_reset_tokens', 'expire' => 60, 'throttle' => 60],
        // Invitations: set the first password. Valid 72 hours.
        'admin_invites' => ['provider' => 'admin_users', 'table' => 'admin_invitation_tokens', 'expire' => 4320, 'throttle' => 0],
        'merchant_invites' => ['provider' => 'merchant_users', 'table' => 'merchant_invitation_tokens', 'expire' => 4320, 'throttle' => 0],
        'agent_invites' => ['provider' => 'agent_users', 'table' => 'agent_invitation_tokens', 'expire' => 4320, 'throttle' => 0],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
