<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentSettlement;
use App\Services\Agents\Rewards;
use App\Services\Agents\Settlements;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 代理店精算: every agent's rewards of a month (estimates), and the confirmed statements. */
class AgentRewardController extends Controller
{
    public function index(Request $request, Rewards $rewards, Settlements $settlements): View
    {
        [$periods, $period] = $this->period($request);
        $settled = AgentSettlement::where('period', $period)->get()->keyBy('agent_id');
        // A confirmed agent shows its settlement's figures; the others the live estimate.
        $rows = Agent::with('rank')->orderBy('code')->get()->map(fn ($a) => ['agent' => $a] + $rewards->statement($a, $period, $settled[$a->id] ?? false));

        return view('admin.agent-rewards.index', ['periods' => $periods, 'period' => $period, 'rows' => $rows, 'settled' => $settled,
            'pending' => $settlements->pending($period)->count(), 'blockers' => $settlements->blockers($period),
            'dueOn' => Settlements::dueOn($period), 'canConfirm' => $request->user('admin')->hasRole('super', 'admin', 'accounting'),
            'canEditSource' => $request->user('admin')->hasRole('super', 'admin'),
            'transfer' => AgentSettlementController::transferRows($period), 'sourceReady' => ! in_array('', AgentSettlementController::source(), true)]);
    }

    public function show(Request $request, Agent $agent, Rewards $rewards): View
    {
        [$periods, $period] = $this->period($request);

        return view('admin.agent-rewards.show', ['periods' => $periods, 'period' => $period, 'a' => $agent->load('rank'), 'r' => $rewards->statement($agent, $period)]);
    }

    private function period(Request $request): array
    {
        $periods = Rewards::periods();

        return [$periods, in_array($request->query('period'), $periods, true) ? $request->query('period') : $periods[0]];
    }
}
