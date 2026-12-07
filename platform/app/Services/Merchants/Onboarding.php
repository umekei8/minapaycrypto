<?php

namespace App\Services\Merchants;

use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Services\Auth\Invitations;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Creates an active merchant with its owner account and sends the owner the
 * password-setup e-mail (admin proxy registration and approved applications).
 */
class Onboarding
{
    public function __construct(private Invitations $invitations) {}

    /**
     * @param  array<string, mixed>  $attributes  merchant columns (without code)
     * @return array{0: Merchant, 1: MerchantUser, 2: bool} merchant, owner, whether the mail was sent
     */
    public function create(array $attributes, string $ownerName, string $ownerEmail, object $actor, array $audit = []): array
    {
        [$merchant, $owner] = DB::transaction(function () use ($attributes, $ownerName, $ownerEmail, $actor, $audit) {
            $merchant = Merchant::create($attributes + ['code' => Merchant::nextCode()]);
            $owner = MerchantUser::create([
                'merchant_id' => $merchant->id, 'name' => $ownerName, 'email' => $ownerEmail,
                'password' => Invitations::randomPassword(), 'role' => 'owner',
            ]);
            AuditLog::record('merchant.created', $actor, $merchant, null,
                ['code' => $merchant->code, 'store_name' => $merchant->store_name, 'owner_email' => $owner->email] + $audit);

            return [$merchant, $owner];
        });
        try {
            $this->invitations->send($owner);
            $sent = true;
        } catch (Throwable $e) {
            report($e);
            $sent = false;
        }

        return [$merchant, $owner, $sent];
    }
}
