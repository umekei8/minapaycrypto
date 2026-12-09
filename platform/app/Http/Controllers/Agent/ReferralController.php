<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\AgentJoinFee;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 代理店紹介 (mockup g-refer) and the agent's own join fee invoice. */
class ReferralController extends Controller
{
    public function index(Request $request): View
    {
        $agent = $request->user('agent')->agent;

        return view('agent.referrals', [
            'portal' => Portal::Agent, 'rate' => $agent->load('rank')->rank->termsOn()?->referral_rate,
            'agents' => Agent::with('rank')->where('referrer_agent_id', $agent->id)->orderByDesc('id')->get(),
            'fees' => AgentJoinFee::where('referrer_agent_id', $agent->id)->where('status', '!=', 'void')->get()->keyBy('agent_id'),
            'applications' => AgentApplication::with('rank')->where('referrer_agent_id', $agent->id)->whereIn('status', [...AgentApplication::OPEN, 'rejected'])->orderByDesc('id')->limit(50)->get(),
            'own' => AgentJoinFee::where('agent_id', $agent->id)->where('status', '!=', 'void')->orderByDesc('id')->get(),
        ]);
    }

    public function joinFee(Request $request, AgentJoinFee $fee): View
    {
        abort_unless($fee->agent_id === $request->user('agent')->agent_id && $fee->status !== 'void', 404);

        return view('agent.join-fee', ['portal' => Portal::Agent, 'f' => $fee->load('agent')]);
    }

    /** The invoice for an agent that cannot log in yet (waiting for this payment): reached by the signed link in the mail. */
    public function signedJoinFee(AgentJoinFee $fee): View
    {
        abort_if($fee->status === 'void', 404);

        return view('agent.join-fee-public', ['portal' => Portal::Agent, 'f' => $fee->load('agent')]);
    }
}
