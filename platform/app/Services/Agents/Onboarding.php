<?php

namespace App\Services\Agents;

use App\Models\Agent;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Services\Auth\Invitations;
use Illuminate\Support\Facades\DB;

/**
 * Creates an agent with its owner account (proxy registration and approved applications). A rank without a
 * join fee is active at once and the owner gets the password-setup e-mail; with a join fee the agent waits
 * for the payment (status awaiting_fee): the invoice is issued and mailed, and JoinFees::markPaid activates it.
 */
class Onboarding
{
    public function __construct(private Welcome $welcome, private JoinFees $joinFees) {}

    /** @return array{0: Agent, 1: AgentUser, 2: bool} agent, owner, whether the mail was sent */
    public function create(array $attributes, string $ownerName, object $actor, array $audit = []): array
    {
        [$agent, $owner] = DB::transaction(function () use ($attributes, $ownerName, $actor, $audit) {
            // The status is decided before the row is written, so an agent waiting for its join fee never gets an
            // activation time (the monthly fee starts with JoinFees::activate).
            $agent = new Agent($attributes + ['code' => Agent::nextCode()]);
            $agent->status = $this->joinFees->amountFor($agent) > 0 ? 'awaiting_fee' : 'active';
            $agent->save();
            $owner = AgentUser::create(['agent_id' => $agent->id, 'name' => $ownerName, 'email' => $agent->email,
                'password' => Invitations::randomPassword(), 'role' => 'owner']);
            AuditLog::record('agent.created', $actor, $agent, null, ['code' => $agent->code, 'rank' => $agent->rank->code, 'owner_email' => $owner->email] + $audit);

            return [$agent, $owner];
        });
        // A rank with a join fee gets its invoice now when it can be issued (else from the agent's page later);
        // the login invitation follows the payment.
        if ($agent->status === 'awaiting_fee') {
            $this->joinFees->issue($agent, $actor);

            return [$agent, $owner, false];
        }

        return [$agent, $owner, $this->welcome->send($agent, $owner)];
    }
}
