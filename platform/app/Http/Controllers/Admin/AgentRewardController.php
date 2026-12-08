<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Services\Agents\Rewards;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 代理店精算 (estimates for now): every agent's rewards of a month. */
class AgentRewardController extends Controller
{
    public function index(Request $request, Rewards $rewards): View
    {
        [$periods, $period] = $this->period($request);
        $rows = Agent::with('rank')->orderBy('code')->get()->map(fn ($a) => ['agent' => $a] + $rewards->forMonth($a, $period));

        return view('admin.agent-rewards.index', ['periods' => $periods, 'period' => $period, 'rows' => $rows]);
    }

    public function show(Request $request, Agent $agent, Rewards $rewards): View
    {
        [$periods, $period] = $this->period($request);

        return view('admin.agent-rewards.show', ['periods' => $periods, 'period' => $period, 'a' => $agent->load('rank'), 'r' => $rewards->forMonth($agent, $period)]);
    }

    private function period(Request $request): array
    {
        $periods = Rewards::periods();

        return [$periods, in_array($request->query('period'), $periods, true) ? $request->query('period') : $periods[0]];
    }
}
