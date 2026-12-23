<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\BusinessCardOrder;
use App\Models\TerminalOrder;
use App\Services\Billing\OrderRefunds;
use App\Services\BusinessCards\BusinessCardOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** 名刺の受注: business card orders from agents, managed by status (入金確認 → 手配中 → 発送; キャンセル only before 手配中;
 * a paid order then waits for its refund: 要返金 → 返金済). A lost race returns to the page with a message. */
class BusinessCardOrderController extends Controller
{
    private const STALE = '状態が変わったため操作できませんでした。画面を更新してください。';

    public function __construct(private BusinessCardOrders $orders) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = in_array($status, ['overdue', 'refund'], true) || array_key_exists((string) $status, BusinessCardOrder::STATUS) ? $status : null;
        $orders = BusinessCardOrder::with('agent')
            ->when($status === 'overdue', fn ($q) => $q->where('status', 'unpaid')->where('due_on', '<', today()))
            ->when($status === 'refund', fn ($q) => $q->where('refund_status', 'pending'))
            ->when($status && ! in_array($status, ['overdue', 'refund'], true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->simplePaginate(50)->withQueryString();

        return view('admin.business-card-orders.index', ['orders' => $orders, 'status' => $status, 'blockers' => $this->orders->blockers(),
            'counts' => BusinessCardOrder::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'overdue' => BusinessCardOrder::where('status', 'unpaid')->where('due_on', '<', today())->count(),
            'refunds' => BusinessCardOrder::where('refund_status', 'pending')->count()]);
    }

    public function show(Request $request, BusinessCardOrder $cardOrder): View
    {
        $admin = $request->user('admin');

        return view('admin.business-card-orders.show', [
            'o' => $cardOrder->load('agent'),
            'logs' => AuditLog::where('subject_type', 'BusinessCardOrder')->where('subject_id', $cardOrder->id)->latest('id')->get(),
            'admins' => AdminUser::pluck('name', 'id'),
            'canPay' => $admin->hasRole('super', 'admin', 'accounting'), 'canManage' => $admin->hasRole('super', 'admin'),
        ]);
    }

    public function markPaid(Request $request, BusinessCardOrder $cardOrder): RedirectResponse
    {
        $data = $request->validate(['paid_on' => ['required', 'date', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:255']],
            [], ['paid_on' => '入金日', 'note' => 'メモ']);
        if (! $this->orders->markPaid($cardOrder, $data['paid_on'], $data['note'] ?? null, $request->user('admin'))) {
            return back()->with('error', self::STALE);
        }

        return back()->with('status', '入金確認済にし、代理店にメールで知らせました。');
    }

    public function produce(Request $request, BusinessCardOrder $cardOrder): RedirectResponse
    {
        if (! $this->orders->produce($cardOrder, $request->user('admin'))) {
            return back()->with('error', self::STALE);
        }

        return back()->with('status', '手配中にしました（以後キャンセルできません）。');
    }

    public function ship(Request $request, BusinessCardOrder $cardOrder): RedirectResponse
    {
        $data = $request->validate(['carrier' => ['required', Rule::in(TerminalOrder::CARRIERS)], 'tracking_no' => ['nullable', 'string', 'max:64']],
            [], ['carrier' => '配送業者', 'tracking_no' => '追跡番号']);
        if (! $this->orders->ship($cardOrder, $data['carrier'], $data['tracking_no'] ?? null, $request->user('admin'))) {
            return back()->with('error', self::STALE);
        }

        return back()->with('status', '発送済にし、代理店にメールで知らせました。');
    }

    public function cancel(Request $request, BusinessCardOrder $cardOrder): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        if (! $this->orders->cancel($cardOrder, $data['reason'], $request->user('admin'))) {
            return back()->with('error', BusinessCardOrders::cancelRefusal($cardOrder));
        }

        return back()->with('status', '注文をキャンセルし、代理店にメールで知らせました。'.($cardOrder->refund_status === 'pending'
            ? '入金済みのため「要返金」にし、運営（'.OrderRefunds::address($cardOrder).'）にメールで知らせました。返金したら「返金済にする」で記録してください。' : ''));
    }

    /** 返金済: the refund of a paid, then canceled order was transferred to the agent. */
    public function refunded(Request $request, BusinessCardOrder $cardOrder, OrderRefunds $refunds): RedirectResponse
    {
        $data = $request->validate(['refunded_on' => ['required', 'date', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:255']],
            [], ['refunded_on' => '返金日', 'note' => 'メモ']);
        if (! $refunds->markRefunded($cardOrder, $data['refunded_on'], $data['note'] ?? null, $request->user('admin'))) {
            return back()->with('error', self::STALE);
        }

        return back()->with('status', '返金済にしました。');
    }
}
