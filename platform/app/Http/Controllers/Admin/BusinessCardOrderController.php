<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\BusinessCardOrder;
use App\Models\TerminalOrder;
use App\Services\BusinessCards\BusinessCardOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** 名刺の受注: business card orders from agents, managed by status (入金確認 → 手配中 → 発送; キャンセル only before 手配中). */
class BusinessCardOrderController extends Controller
{
    public function __construct(private BusinessCardOrders $orders) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = $status === 'overdue' || array_key_exists((string) $status, BusinessCardOrder::STATUS) ? $status : null;
        $orders = BusinessCardOrder::with('agent')
            ->when($status === 'overdue', fn ($q) => $q->where('status', 'unpaid')->where('due_on', '<', today()))
            ->when($status && $status !== 'overdue', fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->simplePaginate(50)->withQueryString();

        return view('admin.business-card-orders.index', ['orders' => $orders, 'status' => $status, 'blockers' => $this->orders->blockers(),
            'counts' => BusinessCardOrder::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'overdue' => BusinessCardOrder::where('status', 'unpaid')->where('due_on', '<', today())->count()]);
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
        abort_unless($this->orders->markPaid($cardOrder, $data['paid_on'], $data['note'] ?? null, $request->user('admin')), 409);

        return back()->with('status', '入金確認済にし、代理店にメールで知らせました。');
    }

    public function produce(Request $request, BusinessCardOrder $cardOrder): RedirectResponse
    {
        abort_unless($this->orders->produce($cardOrder, $request->user('admin')), 409);

        return back()->with('status', '手配中にしました（以後キャンセルできません）。');
    }

    public function ship(Request $request, BusinessCardOrder $cardOrder): RedirectResponse
    {
        $data = $request->validate(['carrier' => ['required', Rule::in(TerminalOrder::CARRIERS)], 'tracking_no' => ['nullable', 'string', 'max:64']],
            [], ['carrier' => '配送業者', 'tracking_no' => '追跡番号']);
        abort_unless($this->orders->ship($cardOrder, $data['carrier'], $data['tracking_no'] ?? null, $request->user('admin')), 409);

        return back()->with('status', '発送済にし、代理店にメールで知らせました。');
    }

    public function cancel(Request $request, BusinessCardOrder $cardOrder): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        abort_unless($this->orders->cancel($cardOrder, $data['reason'], $request->user('admin')), 409);

        return back()->with('status', '注文をキャンセルし、代理店にメールで知らせました。'.($cardOrder->paid_on ? '入金済みのため、返金は別途お手続きください。' : ''));
    }
}
