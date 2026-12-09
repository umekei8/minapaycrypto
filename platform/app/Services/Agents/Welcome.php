<?php

namespace App\Services\Agents;

use App\Mail\AgentEnabledMail;
use App\Models\Agent;
use App\Models\AgentUser;
use App\Services\Auth\Invitations;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The mail an agent gets when it can start: an agent that is also a merchant uses the merchant portal's login
 * (no password of its own), any other agent gets the password-setup invitation of the agent portal.
 */
class Welcome
{
    public function __construct(private Invitations $invitations) {}

    public function send(Agent $agent, AgentUser $owner): bool
    {
        try {
            if ($agent->merchant_id) {
                Mail::to($agent->email)->send(new AgentEnabledMail($agent));
            } else {
                $this->invitations->send($owner);
            }

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
