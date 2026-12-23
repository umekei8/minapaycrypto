<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\AgentSettlement;
use App\Services\Agents\Rewards;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 報酬管理: the selected month in detail (estimate until confirmed), recent months and confirmed statements. */
class RewardController extends Controller
{
    public function index(Request $request, Rewards $rewards): View
    {
        $agent = $request->user('agent')->agent->load('rank');
        // Months before the agent registered have nothing to show.
        $first = $agent->created_at->format('Y-m');
        $periods = array_values(array_filter(Rewards::periods(), fn ($p) => $p >= $first)) ?: [Rewards::periods()[0]];
        $period = in_array($request->query('period'), $periods, true) ? $request->query('period') : $periods[0];

        $settlements = AgentSettlement::where('agent_id', $agent->id)->orderByDesc('period')->get()->keyBy('period');

        // Confirmed months show the settlement's figures; the others the live estimate.
        return view('agent.rewards', ['periods' => $periods, 'period' => $period, 'r' => $rewards->statement($agent, $period, $settlements[$period] ?? false),
            'summary' => collect(array_slice($periods, 0, 6))->map(fn ($p) => $rewards->statement($agent, $p, $settlements[$p] ?? false)),
            'settlements' => $settlements]);
    }

    public function settlement(Request $request, AgentSettlement $settlement): View
    {
        abort_unless($settlement->agent_id === $request->user('agent')->agent_id, 404);

        return view('agent.settlement', ['s' => $settlement->load('agent')]);
    }
}
