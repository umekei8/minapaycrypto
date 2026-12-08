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
        $periods = Rewards::periods();
        $period = in_array($request->query('period'), $periods, true) ? $request->query('period') : $periods[0];
        $agent = $request->user('agent')->agent->load('rank');

        return view('agent.rewards', ['periods' => $periods, 'period' => $period, 'r' => $rewards->forMonth($agent, $period),
            'summary' => collect(array_slice($periods, 0, 6))->map(fn ($p) => $rewards->forMonth($agent, $p)),
            'settlements' => AgentSettlement::where('agent_id', $agent->id)->orderByDesc('period')->get()->keyBy('period')]);
    }

    public function settlement(Request $request, AgentSettlement $settlement): View
    {
        abort_unless($settlement->agent_id === $request->user('agent')->agent_id, 404);

        return view('agent.settlement', ['s' => $settlement->load('agent')]);
    }
}
