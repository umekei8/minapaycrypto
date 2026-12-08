<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Terminal;
use App\Models\TerminalOrder;
use App\Services\Terminals\TerminalOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 端末の受注管理: payment confirmation, serial assignment (creates the terminals owned by
 * the agent), shipping with tracking number, cancellation.
 */
class TerminalOrderController extends Controller
{
    public function __construct(private TerminalOrders $orders) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = $status === 'overdue' || array_key_exists((string) $status, TerminalOrder::STATUS) ? $status : null;
        $orders = TerminalOrder::with('agent')
            ->when($status === 'overdue', fn ($q) => $q->where('status', 'unpaid')->where('due_on', '<', today()))
            ->when($status && $status !== 'overdue', fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->simplePaginate(50)->withQueryString();

        return view('admin.terminal-orders.index', ['orders' => $orders, 'status' => $status, 'blockers' => $this->orders->blockers(),
            'counts' => TerminalOrder::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'overdue' => TerminalOrder::where('status', 'unpaid')->where('due_on', '<', today())->count()]);
    }

    public function show(Request $request, TerminalOrder $order): View
    {
        $admin = $request->user('admin');

        return view('admin.terminal-orders.show', [
            'o' => $order->load('agent'), 'terminals' => $order->terminals()->orderBy('device_no')->get(),
            'logs' => AuditLog::where('subject_type', 'TerminalOrder')->where('subject_id', $order->id)->latest('id')->get(),
            'admins' => AdminUser::pluck('name', 'id'),
            'canPay' => $admin->hasRole('super', 'admin', 'accounting'), 'canShip' => $admin->hasRole('super', 'admin'),
        ]);
    }

    public function markPaid(Request $request, TerminalOrder $order): RedirectResponse
    {
        $data = $request->validate(['paid_on' => ['required', 'date', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:255']],
            [], ['paid_on' => '入金日', 'note' => 'メモ']);
        abort_unless($order->status === 'unpaid', 409);
        $order->update(['status' => 'paid', 'paid_on' => $data['paid_on'], 'payment_note' => $data['note'] ?? null]);
        AuditLog::record('terminal_order.paid', $request->user('admin'), $order, ['status' => 'unpaid'], ['status' => 'paid', 'paid_on' => $data['paid_on']], $data['note'] ?? null);
        $this->orders->mail($order, 'paid');

        return back()->with('status', '入金確認済にし、代理店にメールで知らせました。');
    }

    /** One serial per line; exactly the ordered quantity. Re-assigning replaces the earlier list. */
    public function assign(Request $request, TerminalOrder $order): RedirectResponse
    {
        abort_unless(in_array($order->status, ['paid', 'preparing'], true), 409);
        $serials = collect(preg_split('/\R/', (string) $request->input('serials')))->map(fn ($s) => trim($s))->filter()->values();
        $request->merge(['serial_list' => $serials->all()]);
        $request->validate([
            'serial_list' => ['required', 'array', 'size:'.$order->quantity],
            'serial_list.*' => ['string', 'max:64', 'regex:/^[A-Za-z0-9\-_.]+$/', 'distinct',
                Rule::unique('terminals', 'serial')->where(fn ($q) => $q->where(fn ($w) => $w->whereNull('terminal_order_id')->orWhere('terminal_order_id', '!=', $order->id)))],
        ], ['serial_list.size' => 'シリアルは注文台数と同じ :size 件を入力してください。', 'serial_list.required' => 'シリアルを入力してください。',
            'serial_list.*.unique' => ':input はすでに登録されている端末です。', 'serial_list.*.distinct' => 'シリアルが重複しています。',
            'serial_list.*.regex' => ':input に使えない文字が含まれています。'], ['serial_list' => 'シリアル', 'serial_list.*' => 'シリアル']);

        DB::transaction(function () use ($order, $serials, $request) {
            $order = TerminalOrder::lockForUpdate()->findOrFail($order->id);
            $old = $order->terminals()->pluck('serial')->all();
            $order->terminals()->whereNull('merchant_id')->delete();
            foreach ($serials as $s) {
                Terminal::create(['serial' => $s, 'device_no' => Terminal::nextDeviceNo(), 'owner_agent_id' => $order->agent_id,
                    'terminal_order_id' => $order->id, 'status' => 'stock']);
            }
            $order->update(['status' => 'preparing']);
            AuditLog::record('terminal_order.assigned', $request->user('admin'), $order, $old ? ['serials' => $old] : null, ['serials' => $serials->all()]);
        });

        return back()->with('status', '端末番号を割り当てました（出荷準備中）。');
    }

    public function ship(Request $request, TerminalOrder $order): RedirectResponse
    {
        abort_unless($order->status === 'preparing', 409);
        $data = $request->validate(['carrier' => ['required', Rule::in(TerminalOrder::CARRIERS)], 'tracking_no' => ['nullable', 'string', 'max:64']],
            [], ['carrier' => '配送業者', 'tracking_no' => '追跡番号']);
        $order->update(['status' => 'shipped', 'carrier' => $data['carrier'], 'tracking_no' => $data['tracking_no'] ?? null, 'shipped_at' => now()]);
        AuditLog::record('terminal_order.shipped', $request->user('admin'), $order, ['status' => 'preparing'], ['status' => 'shipped'] + $data);
        $this->orders->mail($order, 'shipped');

        return back()->with('status', '発送済にし、代理店にメールで知らせました。');
    }

    /** For when the agent cannot confirm the arrival in the portal. */
    public function delivered(Request $request, TerminalOrder $order): RedirectResponse
    {
        abort_unless($order->status === 'shipped', 409);
        $order->update(['status' => 'delivered', 'delivered_at' => now()]);
        AuditLog::record('terminal_order.delivered', $request->user('admin'), $order, ['status' => 'shipped'], ['status' => 'delivered']);

        return back()->with('status', '到着確認済にしました。');
    }

    public function cancel(Request $request, TerminalOrder $order): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        abort_unless(in_array($order->status, ['unpaid', 'paid', 'preparing'], true), 409);
        DB::transaction(function () use ($order, $data, $request) {
            $before = $order->status;
            $order->terminals()->whereNull('merchant_id')->delete();
            $order->update(['status' => 'canceled', 'canceled_at' => now(), 'cancel_reason' => $data['reason']]);
            AuditLog::record('terminal_order.canceled', $request->user('admin'), $order, ['status' => $before], ['status' => 'canceled'], $data['reason']);
        });
        $this->orders->mail($order, 'canceled');

        return back()->with('status', '注文をキャンセルし、代理店にメールで知らせました。'.($order->paid_on ? '入金済みのため、返金は別途お手続きください。' : ''));
    }

    public function resend(Request $request, TerminalOrder $order): RedirectResponse
    {
        abort_if($order->status === 'canceled', 409);
        $this->orders->mail($order, 'placed');
        AuditLog::record('terminal_order.mailed', $request->user('admin'), $order);

        return back()->with('status', '注文受付・請求書のメールを再送しました。');
    }
}
