<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\Payment;
use App\Models\PaymentAlert;
use App\Models\Refund;
use App\Models\Terminal;
use App\Models\TerminalShipment;
use App\Services\Dashboard\Stats;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Stats $stats): View
    {
        $portal = Portal::fromRequest($request);
        $user = $request->user($portal->guard());

        return match ($portal) {
            Portal::Admin => $this->admin($stats),
            Portal::Merchant => $this->merchant($stats, $user->merchant_id),
            default => $this->agent($stats, $user->agent),
        };
    }

    private function admin(Stats $stats): View
    {
        $latest = Payment::whereNotNull('currency')->latest('id')->limit(6)->get();

        return view('dashboard.admin', [
            'portal' => Portal::Admin, 's' => $stats->for(null), 'latest' => $latest,
            'merchants' => Merchant::whereIn('id', $latest->pluck('merchant_id'))->get()->keyBy('id'),
            'terminals' => Terminal::whereIn('id', $latest->pluck('terminal_id')->filter())->pluck('device_no', 'id'),
            'merchantCounts' => Merchant::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'alerts' => PaymentAlert::open()->toBase()->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type'),
            'activeTerminals' => Terminal::where('status', 'active')->count(),
        ]);
    }

    private function merchant(Stats $stats, int $merchantId): View
    {
        $latest = Payment::where('merchant_id', $merchantId)->whereNotNull('currency')->latest('id')->limit(5)->get();

        return view('dashboard.merchant', [
            'portal' => Portal::Merchant, 's' => $stats->for($merchantId), 'latest' => $latest,
            'terminals' => Terminal::whereIn('id', $latest->pluck('terminal_id')->filter())->pluck('device_no', 'id'),
            'alerts' => PaymentAlert::open()->forMerchants()->where('merchant_id', $merchantId)->with('payment')->latest('id')->limit(5)->get(),
            'pendingRefunds' => Refund::where('merchant_id', $merchantId)->where('status', 'pending')->count(),
        ]);
    }

    private function agent(Stats $stats, Agent $agent): View
    {
        $ids = $agent->merchants()->pluck('id')->all();

        return view('dashboard.agent', [
            'portal' => Portal::Agent, 'agent' => $agent, 's' => $stats->for($ids),
            'merchantCounts' => $agent->merchants()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'reviewing' => MerchantApplication::where('agent_id', $agent->id)->whereIn('status', MerchantApplication::OPEN)->count(),
            'pendingShipments' => TerminalShipment::with('merchant')->where('agent_id', $agent->id)->where('status', 'requested')->orderBy('due_on')->limit(5)->get(),
        ]);
    }
}
