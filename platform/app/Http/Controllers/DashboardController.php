<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\AuditLog;
use App\Models\BusinessCardOrder;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\MerchantChangeRequest;
use App\Models\MerchantInitialFee;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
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
use App\Support\PaymentView;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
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
            Portal::Merchant => $this->merchant($stats, $user),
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
            ['オンライン初期費用の入金待ち（本番決済の停止中）', route('admin.merchants.index', ['live' => 'blocked']), Merchant::where('online_initial_fee_pending', true)->count()],
            ['オンライン初期費用の未入金（期限超過）', route('admin.bank-imports.index'), MerchantInitialFee::where('status', 'unpaid')->where('due_on', '<', today())->count()],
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
            ['利用料 期限+30日以上（2か月で利用停止・3か月で解約）', route('admin.fee-invoices.index', ['status' => 'suspend']), FeeInvoice::filterSuspensionReview(FeeInvoice::query())->count()],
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

    private function merchant(Stats $stats, MerchantUser $user): View
    {
        $merchantId = $user->merchant_id;
        $latest = Payment::where('merchant_id', $merchantId)->whereNotNull('currency')->latest('id')->limit(5)->get();

        return view('dashboard.merchant', [
            'portal' => Portal::Merchant, 's' => $stats->for($merchantId), 'latest' => $latest,
            'terminals' => Terminal::whereIn('id', $latest->pluck('terminal_id')->filter())->pluck('device_no', 'id'),
            'alerts' => PaymentAlert::open()->forMerchants()->where('merchant_id', $merchantId)->whereNull('merchant_ack_at')->with('payment')->latest('id')->limit(10)->get(),
            'pendingRefunds' => Refund::where('merchant_id', $merchantId)->where('status', 'pending')->count(),
            'unmatched' => UnmatchedTransfer::where('merchant_id', $merchantId)->where('status', 'open')->count(),
            'setup' => $this->merchantSetup($user),
        ]);
    }

    /**
     * はじめにやること: the first steps of a new merchant, each [key, title, detail, done, button label, url].
     * Null once the required ones (wallet, terminal) are done, or after the user closed the box.
     */
    private function merchantSetup(MerchantUser $user): ?array
    {
        $m = $user->merchant;
        if ($user->setup_hidden_at) {
            return null;
        }
        $wallets = MerchantWallet::where('merchant_id', $m->id)->where('status', 'active')->distinct()->count('currency');
        $usesTerminal = in_array($m->usage, ['both', 'terminal'], true);
        $activated = $usesTerminal && Terminal::where('merchant_id', $m->id)->whereNotNull('activated_at')->exists();
        $settings = AuditLog::where('subject_type', 'Merchant')->where('subject_id', $m->id)
            ->whereIn('action', ['merchant.settings_updated', 'merchant.settings_confirmed'])->exists();
        $totp = $user->usesTotp();

        $steps = [];
        if ($m->liveBlocked()) {
            // オンラインのみ: live payments start once the initial fee is paid (test mode works meanwhile).
            $fee = MerchantInitialFee::where('merchant_id', $m->id)->where('status', 'unpaid')->latest('id')->first();
            $steps[] = ['initial_fee', '初期費用のお支払い', $fee ? 'オンライン初期費用（'.PaymentView::yen($fee->amount_jpy).'）を '.$fee->due_on->format('Y-m-d').' までにお振込みください。ご入金の確認後に本番の決済が使えます'
                : 'オンライン初期費用の請求書を準備しています。ご入金の確認後に本番の決済が使えます', false,
                '請求書を見る', $fee ? route('merchant.initial-fees.show', $fee) : route('merchant.fee-invoices.index')];
        }
        $steps = [...$steps,
            ['wallet', 'ウォレット登録', $wallets ? "登録済み {$wallets} 通貨" : 'お支払いを受け取るウォレットを登録します（必須）', $wallets > 0,
                $wallets ? '確認・追加する' : '登録する', route('merchant.wallets.index')],
            ['settings', '決済の設定確認', '決済モード（'.(Merchant::PAYMENT_MODES[$m->payment_mode] ?? $m->payment_mode).'）・利用料の負担（'
                .(Merchant::FEE_PAYERS[$m->fee_payer] ?? $m->fee_payer).'）・使う通貨', $settings, $settings ? '確認する' : '確認して保存する', route('merchant.settings')],
        ];
        if ($usesTerminal) {
            $steps[] = ['terminal', '端末のアクティベート', $activated ? 'アクティベート済みの端末があります'
                : ($wallets ? '端末が届いたら、アクティベートキーを発行して端末に入力します' : '先にウォレットを登録してください'),
                $activated, $activated ? '端末管理へ' : 'キーを発行する', route('merchant.terminals.index')];
        }
        $steps[] = ['totp', '二段階認証（認証アプリ・任意）', $totp ? '認証アプリを設定済みです' : 'ログインを認証アプリで守ります（メールでの確認でも使えます）',
            $totp, $totp ? '確認する' : '設定する', route('merchant.security')];

        if ($wallets > 0 && (! $usesTerminal || $activated) && ! $m->liveBlocked()) {
            return null;
        }

        return $steps;
    }

    /** 閉じる on the setup checklist: not shown again to this user. */
    public function hideSetup(Request $request): RedirectResponse
    {
        $request->user('merchant')->forceFill(['setup_hidden_at' => now()])->save();

        return redirect()->route('merchant.dashboard')->with('status', '「はじめにやること」を閉じました。各項目はメニューからいつでも設定できます。');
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
