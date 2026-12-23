<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\Terminal;
use App\Models\TerminalOrder;
use App\Services\Banking\Receivables;
use App\Services\Billing\OrderRefunds;
use App\Services\Terminals\TerminalOrders;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 端末の受注管理: payment confirmation, serial assignment (creates the terminals owned by
 * the agent), shipping with tracking number, cancellation (a paid order then waits for its refund: 要返金 → 返金済).
 * Every change re-reads the order under a row lock; a lost race returns to the page with a message.
 */
class TerminalOrderController extends Controller
{
    public function __construct(private TerminalOrders $orders) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = in_array($status, ['overdue', 'refund'], true) || array_key_exists((string) $status, TerminalOrder::STATUS) ? $status : null;
        $orders = TerminalOrder::with('agent')
            ->when($status === 'overdue', fn ($q) => $q->where('status', 'unpaid')->where('due_on', '<', today()))
            ->when($status === 'refund', fn ($q) => $q->where('refund_status', 'pending'))
            ->when($status && ! in_array($status, ['overdue', 'refund'], true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->simplePaginate(50)->withQueryString();

        return view('admin.terminal-orders.index', ['orders' => $orders, 'status' => $status, 'blockers' => $this->orders->blockers(),
            'counts' => TerminalOrder::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'overdue' => TerminalOrder::where('status', 'unpaid')->where('due_on', '<', today())->count(),
            'refunds' => TerminalOrder::where('refund_status', 'pending')->count()]);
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
        if (! app(Receivables::class)->pay('order', $order, $data['paid_on'], $data['note'] ?? null, $request->user('admin'))) {
            return back()->with('error', TerminalOrders::STALE);
        }

        return back()->with('status', '入金確認済にし、代理店にメールで知らせました。');
    }

    /** One serial per line; exactly the ordered quantity. Re-assigning replaces the earlier list. */
    public function assign(Request $request, TerminalOrder $order): RedirectResponse
    {
        if (! in_array($order->status, ['paid', 'preparing'], true)) {
            return back()->with('error', TerminalOrders::STALE);
        }
        $serials = collect(preg_split('/\R/u', (string) $request->input('serials')))->map(fn ($s) => Input::code($s))->filter()->values();
        $request->merge(['serial_list' => $serials->all()]);
        $request->validate([
            'serial_list' => ['required', 'array', 'size:'.$order->quantity],
            'serial_list.*' => ['string', 'max:64', 'regex:/^[A-Za-z0-9\-_.]+$/', 'distinct:ignore_case',
                Rule::unique('terminals', 'serial')->where(fn ($q) => $q->where(fn ($w) => $w->whereNull('terminal_order_id')->orWhere('terminal_order_id', '!=', $order->id))),
                fn ($a, $v, $fail) => is_string($v) && Terminal::serialClash($v, null, $order->id) && $fail("{$v} はすでに登録されている端末です（大文字・小文字だけが違うシリアル）。")],
        ], ['serial_list.size' => 'シリアルは注文台数と同じ :size 件を入力してください。', 'serial_list.required' => 'シリアルを入力してください。',
            'serial_list.*.unique' => ':input はすでに登録されている端末です。', 'serial_list.*.distinct' => 'シリアルが重複しています。',
            'serial_list.*.regex' => ':input に使えない文字が含まれています。'], ['serial_list' => 'シリアル', 'serial_list.*' => 'シリアル']);

        $done = DB::transaction(function () use ($order, $serials, $request) {
            $order = TerminalOrder::lockForUpdate()->find($order->id);
            // Checked again under the lock: a cancellation may have come in after the page was loaded.
            if (! $order || ! in_array($order->status, ['paid', 'preparing'], true)) {
                return false;
            }
            $old = $order->terminals()->pluck('serial')->all();
            $order->terminals()->whereNull('merchant_id')->delete();
            foreach ($serials as $s) {
                Terminal::create(['serial' => $s, 'device_no' => Terminal::nextDeviceNo(), 'owner_agent_id' => $order->agent_id,
                    'terminal_order_id' => $order->id, 'status' => 'stock']);
            }
            $order->update(['status' => 'preparing']);
            AuditLog::record('terminal_order.assigned', $request->user('admin'), $order, $old ? ['serials' => $old] : null, ['serials' => $serials->all()]);

            return true;
        });

        return $done ? back()->with('status', '端末番号を割り当てました（出荷準備中）。') : back()->with('error', TerminalOrders::STALE);
    }

    public function ship(Request $request, TerminalOrder $order): RedirectResponse
    {
        $data = $request->validate(['carrier' => ['required', Rule::in(TerminalOrder::CARRIERS)], 'tracking_no' => ['nullable', 'string', 'max:64']],
            [], ['carrier' => '配送業者', 'tracking_no' => '追跡番号']);
        if (! $this->orders->ship($order, $data['carrier'], $data['tracking_no'] ?? null, $request->user('admin'))) {
            return back()->with('error', TerminalOrders::STALE);
        }

        return back()->with('status', '発送済にし、代理店にメールで知らせました。');
    }

    /** For when the agent cannot confirm the arrival in the portal. */
    public function delivered(Request $request, TerminalOrder $order): RedirectResponse
    {
        if (! $this->orders->delivered($order, $request->user('admin'))) {
            return back()->with('error', TerminalOrders::STALE);
        }

        return back()->with('status', '到着確認済にしました。');
    }

    public function cancel(Request $request, TerminalOrder $order): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        if (! $this->orders->cancel($order, TerminalOrders::ADMIN_CANCELABLE, $data['reason'], $data['reason'], $request->user('admin'))) {
            return back()->with('error', TerminalOrders::STALE);
        }

        return back()->with('status', '注文をキャンセルし、代理店にメールで知らせました。'.($order->refund_status === 'pending'
            ? '入金済みのため「要返金」にし、運営（'.OrderRefunds::address($order).'）にメールで知らせました。返金したら「返金済にする」で記録してください。' : ''));
    }

    /** 返金済: the refund of a paid, then canceled order was transferred to the agent. */
    public function refunded(Request $request, TerminalOrder $order, OrderRefunds $refunds): RedirectResponse
    {
        $data = $request->validate(['refunded_on' => ['required', 'date', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:255']],
            [], ['refunded_on' => '返金日', 'note' => 'メモ']);
        if (! $refunds->markRefunded($order, $data['refunded_on'], $data['note'] ?? null, $request->user('admin'))) {
            return back()->with('error', TerminalOrders::STALE);
        }

        return back()->with('status', '返金済にしました。');
    }

    public function resend(Request $request, TerminalOrder $order): RedirectResponse
    {
        if ($order->status === 'canceled') {
            return back()->with('error', TerminalOrders::STALE);
        }
        $this->orders->mail($order, 'placed');
        AuditLog::record('terminal_order.mailed', $request->user('admin'), $order);

        return back()->with('status', '注文受付・請求書のメールを再送しました。');
    }
}
