<?php

namespace Tests\Feature\Adversarial;

use App\Mail\LoginCodeMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\Merchant;
use App\Models\MerchantUser;
use Illuminate\Support\Facades\Mail;

/** One merchant owner, one agent owner and one admin, with known passwords; plus the e-mailed login code. */
trait PortalAccounts
{
    protected const MERCHANT_PW = 'correct-horse-42';

    protected const AGENT_PW = 'agent-horse-4242';

    protected const ADMIN_PW = 'admin-horse-4242';

    protected function merchantOwner(string $code = 'M-0001', string $email = 'owner@example.com'): MerchantUser
    {
        $m = Merchant::create([
            'code' => $code, 'business_type' => 'sole', 'company' => 'Sample', 'store_name' => '喫茶みなと',
            'industry' => 'food', 'usage' => 'terminal', 'representative' => 'Rep', 'email' => 'shop-'.$code.'@example.com',
            'phone' => '000', 'enabled_currencies' => ['BTC'],
        ]);

        return MerchantUser::create(['merchant_id' => $m->id, 'name' => 'Owner', 'email' => $email, 'password' => self::MERCHANT_PW]);
    }

    protected function agentOwner(MerchantUser $merchantUser, string $email = 'partner@example.com'): AgentUser
    {
        $agent = Agent::create(['code' => 'A-001', 'merchant_id' => $merchantUser->merchant_id, 'company' => 'X', 'representative' => 'X',
            'email' => 'a@example.com', 'phone' => '0', 'agent_rank_id' => AgentRank::where('code', 'L2')->value('id') ?? AgentRank::first()->id,
            'business_type' => 'corp', 'status' => 'active']);

        return AgentUser::create(['agent_id' => $agent->id, 'name' => 'A', 'email' => $email, 'password' => self::AGENT_PW]);
    }

    protected function adminUser(): AdminUser
    {
        return AdminUser::create(['name' => 'Sato', 'email' => 'sato@example.com', 'password' => self::ADMIN_PW, 'role' => 'super']);
    }

    /** The most recently e-mailed login code. */
    protected function lastCode(): string
    {
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $m) use (&$code) {
            $code = $m->code;

            return true;
        });

        return (string) $code;
    }
}
