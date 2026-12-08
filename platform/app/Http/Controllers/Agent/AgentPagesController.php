<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\MerchantApplication;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Agent portal pages: referral URLs, referred merchants (counts and totals only, no
 * individual payments) and the agent's own registered details.
 */
class AgentPagesController extends Controller
{
    public function urls(Request $request): View
    {
        $code = $request->user('agent')->agent->code;
        $apply = route('merchant.apply.create');

        return view('agent.urls', ['code' => $code, 'urls' => [
            '加盟店申込：端末あり' => $apply.'?ref='.$code.'&type=terminal',
            '加盟店申込：オンラインのみ' => $apply.'?ref='.$code.'&type=online',
            '加盟店申込：お店が選ぶ' => $apply.'?ref='.$code,
            '代理店申込' => route('agent.apply.create').'?ref='.$code,
        ], 'counts' => MerchantApplication::where('agent_id', $request->user('agent')->agent_id)->toBase()
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')]);
    }

    public function merchants(Request $request): View
    {
        $agent = $request->user('agent')->agent;
        $merchants = $agent->merchants()->orderBy('code')->get();
        $month = Payment::whereIn('merchant_id', $merchants->pluck('id')->all() ?: [0])->whereIn('status', ['confirmed', 'overpaid'])
            ->where('confirmed_at', '>=', now()->startOfMonth())->toBase()
            ->selectRaw('merchant_id, count(*) as n, sum(total_jpy) as yen')->groupBy('merchant_id')->get()->keyBy('merchant_id');

        return view('agent.merchants', ['merchants' => $merchants, 'month' => $month,
            'applications' => MerchantApplication::where('agent_id', $agent->id)->whereIn('status', [...MerchantApplication::OPEN, 'rejected'])
                ->orderByDesc('id')->limit(50)->get()]);
    }

    public function profile(Request $request): View
    {
        $agent = $request->user('agent')->agent->load('rank', 'referrer');

        return view('agent.profile', ['a' => $agent, 'term' => $agent->rank->termsOn()]);
    }
}
