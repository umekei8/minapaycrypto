<?php

namespace App\Services\Agents;

use App\Models\Agent;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Services\Auth\Invitations;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Creates an active agent with its owner account, issues the join fee invoice and sends the password-setup e-mail (proxy registration and approved applications). */
class Onboarding
{
    public function __construct(private Invitations $invitations, private JoinFees $joinFees) {}

    /** @return array{0: Agent, 1: AgentUser, 2: bool} agent, owner, whether the mail was sent */
    public function create(array $attributes, string $ownerName, object $actor, array $audit = []): array
    {
        [$agent, $owner] = DB::transaction(function () use ($attributes, $ownerName, $actor, $audit) {
            $agent = Agent::create($attributes + ['code' => Agent::nextCode()]);
            $owner = AgentUser::create(['agent_id' => $agent->id, 'name' => $ownerName, 'email' => $agent->email,
                'password' => Invitations::randomPassword(), 'role' => 'owner']);
            AuditLog::record('agent.created', $actor, $agent, null, ['code' => $agent->code, 'rank' => $agent->rank->code, 'owner_email' => $owner->email] + $audit);

            return [$agent, $owner];
        });
        // A rank with a join fee gets its invoice now when it can be issued (else from the agent's page later).
        if ($this->joinFees->amountFor($agent) > 0) {
            $this->joinFees->issue($agent, $actor);
        }
        try {
            $this->invitations->send($owner);
            $sent = true;
        } catch (Throwable $e) {
            report($e);
            $sent = false;
        }

        return [$agent, $owner, $sent];
    }
}
