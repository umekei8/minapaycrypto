<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\BusinessCardOrder;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\MerchantChangeRequest;
use App\Models\MonthClose;
use App\Models\Payment;
use App\Models\PaymentAlert;
use App\Models\Refund;
use App\Models\Terminal;
use App\Models\TerminalOrder;
use App\Models\TerminalShipment;
use App\Models\UnmatchedTransfer;
use App\Services\Billing\Revenue;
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
            Portal::Admin => $this->admin($stats, app(Revenue::class)),
            Portal::Merchant => $this->merchant($stats, $user->merchant_id),
            default => $this->agent($stats, $user->agent),
        };
    }

    /** "対応が必要なもの": [label, url, count]; an item with nothing to do shows 0. */
    private function adminTodo(): array
    {
        $last = now()->subMonthNoOverflow()->format('Y-m');
        $close = MonthClose::where('period', $last)->first();

        return [
            ['未照合の入金', route('admin.unmatched.index'), UnmatchedTransfer::where('status', 'open')->count()],
            ['加盟店審査（未完了）', route('admin.reviews.index'), MerchantApplication::whereIn('status', MerchantApplication::OPEN)->count()],
            ['加盟店の変更申請', route('admin.reviews.changes.index'), MerchantChangeRequest::where('status', 'pending')->count()],
            ['代理店審査（未完了）', route('admin.agent-reviews.index'), AgentApplication::whereIn('status', AgentApplication::OPEN)->count()],
            ['代理店の加盟金入金待ち', route('admin.agents.index', ['status' => 'awaiting_fee']), Agent::where('status', 'awaiting_fee')->count()],
            ['端末の受注（入金確認済・出荷前）', route('admin.terminal-orders.index'), TerminalOrder::whereIn('status', ['paid', 'preparing'])->count()],
            ['端末代金の未入金（期限超過）', route('admin.terminal-orders.index', ['status' => 'overdue']), TerminalOrder::where('status', 'unpaid')->where('due_on', '<', today())->count()],
            ['端末の返金（要返金）', route('admin.terminal-orders.index', ['status' => 'refund']), TerminalOrder::where('refund_status', 'pending')->count()],
            ['名刺の受注（入金確認済・手配前）', route('admin.business-card-orders.index', ['status' => 'paid']), BusinessCardOrder::where('status', 'paid')->count()],
            ['名刺の手配中（発送前）', route('admin.business-card-orders.index', ['status' => 'producing']), BusinessCardOrder::where('status', 'producing')->count()],
            ['名刺代金の未入金（期限超過）', route('admin.business-card-orders.index', ['status' => 'overdue']), BusinessCardOrder::where('status', 'unpaid')->where('due_on', '<', today())->count()],
            ['名刺の返金（要返金）', route('admin.business-card-orders.index', ['status' => 'refund']), BusinessCardOrder::where('refund_status', 'pending')->count()],
            ['出荷指示（代理店の出荷待ち）', route('admin.shipping.index'), TerminalShipment::where('status', 'requested')->count()],
            ['プラットフォーム利用料の未入金', route('admin.fee-invoices.index', ['status' => 'overdue']), FeeInvoice::where('status', 'unpaid')->where('due_on', '<', today())->count()],
            ['利用料 期限+30日（利用停止の判断）', route('admin.fee-invoices.index', ['status' => 'suspend']), FeeInvoice::filterSuspensionReview(FeeInvoice::query())->count()],
            [MonthClose::label($last).'分の月末レート確定'.($close?->isConfirmed() ? '' : '：未実行'), route('admin.fee-invoices.index'), $close?->isConfirmed() ? 0 : 1],
        ];
    }

    private function admin(Stats $stats, Revenue $revenue): View
    {
        $latest = Payment::whereNotNull('currency')->latest('id')->limit(6)->get();

        return view('dashboard.admin', [
            'portal' => Portal::Admin, 's' => $stats->for(null), 'latest' => $latest,
            'merchants' => Merchant::whereIn('id', $latest->pluck('merchant_id'))->get()->keyBy('id'),
            'terminals' => Terminal::whereIn('id', $latest->pluck('terminal_id')->filter())->pluck('device_no', 'id'),
            'merchantCounts' => Merchant::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'alerts' => PaymentAlert::open()->toBase()->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type'),
            'activeTerminals' => Terminal::where('status', 'active')->count(),
            'todo' => $this->adminTodo(),
            'revenue' => $revenue->forMonth($last = now()->subMonthNoOverflow()->format('Y-m')) + ['period' => $last],
        ]);
    }

    private function merchant(Stats $stats, int $merchantId): View
    {
        $latest = Payment::where('merchant_id', $merchantId)->whereNotNull('currency')->latest('id')->limit(5)->get();

        return view('dashboard.merchant', [
            'portal' => Portal::Merchant, 's' => $stats->for($merchantId), 'latest' => $latest,
            'terminals' => Terminal::whereIn('id', $latest->pluck('terminal_id')->filter())->pluck('device_no', 'id'),
            'alerts' => PaymentAlert::open()->forMerchants()->where('merchant_id', $merchantId)->whereNull('merchant_ack_at')->with('payment')->latest('id')->limit(10)->get(),
            'pendingRefunds' => Refund::where('merchant_id', $merchantId)->where('status', 'pending')->count(),
            'unmatched' => UnmatchedTransfer::where('merchant_id', $merchantId)->where('status', 'open')->count(),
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
