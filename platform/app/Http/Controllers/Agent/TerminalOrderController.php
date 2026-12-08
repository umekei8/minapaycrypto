<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Terminal;
use App\Models\TerminalOrder;
use App\Models\TerminalShipment;
use App\Services\Terminals\TerminalOrders;
use App\Support\Prefectures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** 端末購入（仕入れ）, 注文・請求管理 and 保有端末 in the agent portal. */
class TerminalOrderController extends Controller
{
    private const LABELS = ['quantity' => '台数', 'ship' => 'お届け先', 'ship_name' => 'お届け先の宛名', 'ship_postal' => '郵便番号',
        'ship_address' => '住所', 'ship_phone' => '電話番号'];

    public function __construct(private TerminalOrders $orders) {}

    public function shop(Request $request): View
    {
        $blocked = (bool) $this->orders->blockers();

        return view('agent.orders.shop', ['a' => $request->user('agent')->agent, 'blocked' => $blocked,
            'unit' => $blocked ? null : $this->orders->quote(1)]);
    }

    public function confirm(Request $request): View|RedirectResponse
    {
        if ($this->orders->blockers()) {
            return redirect()->route('agent.shop');
        }
        $data = $this->validated($request);

        $shipTo = $this->shipTo($request, $data);

        return view('agent.orders.confirm', ['data' => $data, 'shipTo' => $shipTo, 'q' => $this->orders->quote((int) $data['quantity'], Prefectures::of($shipTo['address'])),
            'dueDays' => TerminalOrders::DUE_DAYS]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($this->orders->blockers()) {
            return redirect()->route('agent.shop');
        }
        $data = $this->validated($request);
        $order = $this->orders->place($request->user('agent'), (int) $data['quantity'], $this->shipTo($request, $data));

        return redirect()->route('agent.orders.show', $order)->with('status', 'ご注文を受け付けました。請求書をメールでもお送りしています。');
    }

    public function index(Request $request): View
    {
        $agentId = $request->user('agent')->agent_id;

        return view('agent.orders.index', ['orders' => TerminalOrder::where('agent_id', $agentId)->orderByDesc('id')->simplePaginate(50)]);
    }

    public function show(Request $request, TerminalOrder $order): View
    {
        $this->own($request, $order);

        return view('agent.orders.show', ['o' => $order->load('agent'), 'terminals' => $order->terminals()->orderBy('device_no')->get()]);
    }

    public function cancel(Request $request, TerminalOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        abort_unless($order->status === 'unpaid', 409);
        $order->update(['status' => 'canceled', 'canceled_at' => now(), 'cancel_reason' => '代理店によるキャンセル']);
        AuditLog::record('terminal_order.canceled', $request->user('agent'), $order, ['status' => 'unpaid'], ['status' => 'canceled']);
        $this->orders->mail($order, 'canceled');

        return back()->with('status', 'ご注文をキャンセルしました。');
    }

    public function delivered(Request $request, TerminalOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        abort_unless($order->status === 'shipped', 409);
        $order->update(['status' => 'delivered', 'delivered_at' => now()]);
        AuditLog::record('terminal_order.delivered', $request->user('agent'), $order, ['status' => 'shipped'], ['status' => 'delivered']);

        return back()->with('status', '到着を確認しました。端末は「保有・出荷管理」に表示されます。');
    }

    public function stock(Request $request): View
    {
        $agentId = $request->user('agent')->agent_id;
        $terminals = Terminal::with('merchant', 'order')->where('owner_agent_id', $agentId)
            ->whereHas('order', fn ($q) => $q->where('status', 'delivered'))->orderBy('device_no')->get();

        return view('agent.orders.stock', ['terminals' => $terminals,
            'shipments' => TerminalShipment::with('merchant')->where('agent_id', $agentId)
                ->where(fn ($q) => $q->where('status', 'requested')->orWhere('updated_at', '>=', now()->subDays(60)))
                ->orderByRaw("case when status = 'requested' then 0 else 1 end")->orderByDesc('id')->limit(50)->get(),
            'available' => Terminal::query()->inStock($agentId)->count(),
            'inTransit' => TerminalOrder::where('agent_id', $agentId)->whereIn('status', ['paid', 'preparing', 'shipped'])->sum('quantity')]);
    }

    private function own(Request $request, TerminalOrder $order): void
    {
        abort_unless((int) $order->agent_id === (int) $request->user('agent')->agent_id, 404);
    }

    private function validated(Request $request): array
    {
        $other = $request->input('ship') === 'other';

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:'.TerminalOrders::MAX_QUANTITY],
            'ship' => ['required', 'in:registered,other'],
            'ship_name' => [$other ? 'required' : 'nullable', 'string', 'max:100'],
            'ship_postal' => [$other ? 'required' : 'nullable', 'string', 'regex:/^\d{3}-?\d{4}$/'],
            'ship_address' => [$other ? 'required' : 'nullable', 'string', 'max:255'],
            'ship_phone' => [$other ? 'required' : 'nullable', 'string', 'max:32', 'regex:/^[0-9+\-() ]{8,}$/'],
        ], [], self::LABELS);
        // Delivery is domestic only, and the shipping fee depends on the prefecture.
        if (! Prefectures::of($this->shipTo($request, $data)['address'])) {
            throw ValidationException::withMessages([$other ? 'ship_address' : 'ship' => $other
                ? '住所は都道府県名から入力してください（お届けは国内のみです）。'
                : '登録住所から都道府県を読み取れません。「別の住所を指定」で都道府県名から入力するか、運営に登録住所の修正をご依頼ください（お届けは国内のみです）。']);
        }

        return $data;
    }

    private function shipTo(Request $request, array $data): array
    {
        $a = $request->user('agent')->agent;
        if ($data['ship'] === 'registered') {
            return ['name' => $a->company, 'postal' => (string) $a->postal_code, 'address' => (string) $a->address, 'phone' => (string) $a->phone];
        }

        return ['name' => $data['ship_name'], 'postal' => preg_replace('/^(\d{3})-?(\d{4})$/', '$1-$2', $data['ship_postal']),
            'address' => $data['ship_address'], 'phone' => $data['ship_phone']];
    }
}
