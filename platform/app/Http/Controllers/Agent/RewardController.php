<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Services\Agents\Rewards;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 報酬管理 (estimates): the selected month in detail and a summary of recent months. */
class RewardController extends Controller
{
    public function index(Request $request, Rewards $rewards): View
    {
        $periods = Rewards::periods();
        $period = in_array($request->query('period'), $periods, true) ? $request->query('period') : $periods[0];
        $agent = $request->user('agent')->agent->load('rank');

        return view('agent.rewards', ['periods' => $periods, 'period' => $period, 'r' => $rewards->forMonth($agent, $period),
            'summary' => collect(array_slice($periods, 0, 6))->map(fn ($p) => $rewards->forMonth($agent, $p))]);
    }
}
