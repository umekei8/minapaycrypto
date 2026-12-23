<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Concerns\ConfirmsDrafts;
use App\Http\Controllers\Controller;
use App\Models\Terminal;
use App\Models\TerminalOrder;
use App\Models\TerminalShipment;
use App\Services\Terminals\TerminalOrders;
use App\Support\Prefectures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** 端末購入（仕入れ）, 注文・請求管理 and 保有端末 in the agent portal. */
class TerminalOrderController extends Controller
{
    use ConfirmsDrafts;

    private const DRAFT = 'agent-terminal-order';

    private const LABELS = ['quantity' => '台数', 'ship' => 'お届け先', 'ship_name' => 'お届け先の宛名', 'ship_postal' => '郵便番号',
        'ship_address' => '住所', 'ship_phone' => '電話番号'];

    public function __construct(private TerminalOrders $orders) {}

    public function shop(Request $request): View
    {
        $blocked = (bool) $this->orders->blockers();
        // 戻って修正 / Back from the confirm page: the form shows what was entered.
        $this->refillFromDraft($request, self::DRAFT);

        return view('agent.orders.shop', ['a' => $request->user('agent')->agent, 'blocked' => $blocked,
            'unit' => $blocked ? null : $this->orders->quote(1)]);
    }

    /** The form's POST: validate, keep the input as a draft and show the confirm page by GET. */
    public function confirm(Request $request): RedirectResponse
    {
        if ($this->orders->blockers()) {
            return redirect()->route('agent.shop');
        }
        $this->putDraft($request, self::DRAFT, $this->validated($request, $request->all()));

        return redirect()->route('agent.shop.confirm.show');
    }

    public function review(Request $request): View|RedirectResponse
    {
        if ($this->orders->blockers()) {
            return redirect()->route('agent.shop');
        }
        if (! $draft = $this->draft($request, self::DRAFT)) {
            return redirect()->route('agent.shop')->with('error', self::DRAFT_EXPIRED);
        }
        try {
            $data = $this->validated($request, $draft['data']);
        } catch (ValidationException $e) {
            // e.g. the registered address changed since: back to the form with the input and the reason.
            return redirect()->route('agent.shop')->withInput($draft['data'])->withErrors($e->errors());
        }
        $shipTo = $this->shipTo($request, $data);

        return view('agent.orders.confirm', ['token' => $draft['token'], 'shipTo' => $shipTo,
            'q' => $this->orders->quote((int) $data['quantity'], Prefectures::of($shipTo['address'])), 'dueDays' => TerminalOrders::DUE_DAYS]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($this->orders->blockers()) {
            return redirect()->route('agent.shop');
        }
        $token = (string) $request->input('draft', '');
        if ($token === '' && ! $request->has('quantity')) {
            return redirect()->route('agent.shop')->with('error', self::DRAFT_EXPIRED);
        }
        if ($token === '') {
            // A direct post of the whole form (no confirm page).
            $data = $this->validated($request, $request->all());
            $order = $this->orders->place($request->user('agent'), (int) $data['quantity'], $this->shipTo($request, $data));

            return redirect()->route('agent.orders.show', $order)->with('status', 'ご注文を受け付けました。請求書をメールでもお送りしています。');
        }
        // 注文を確定する pressed twice (or Back and again): the order placed the first time.
        if ($done = $this->placedFor($request, self::DRAFT, $token)) {
            return redirect()->route('agent.orders.show', $done)->with('status', 'このご注文はすでに受け付けています。');
        }
        $draft = $this->draft($request, self::DRAFT);
        if (! $draft || ! hash_equals($draft['token'], $token)) {
            return redirect()->route('agent.shop')->with('error', self::DRAFT_EXPIRED);
        }
        try {
            $data = $this->validated($request, $draft['data']);
        } catch (ValidationException $e) {
            return redirect()->route('agent.shop')->withInput($draft['data'])->withErrors($e->errors());
        }
        $number = $this->placeOnce($request, self::DRAFT, $token,
            fn () => $this->orders->place($request->user('agent'), (int) $data['quantity'], $this->shipTo($request, $data))->number);
        $this->forgetDraft($request, self::DRAFT);

        return redirect()->route('agent.orders.show', $number)->with('status', 'ご注文を受け付けました。請求書をメールでもお送りしています。');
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
        if (! $this->orders->cancel($order, TerminalOrders::AGENT_CANCELABLE, '代理店によるキャンセル', null, $request->user('agent'))) {
            return back()->with('error', $order->fresh()->status === 'canceled' ? 'このご注文はすでにキャンセルされています。'
                : 'ご入金の確認後はキャンセルできません。運営までお問い合わせください。');
        }

        return back()->with('status', 'ご注文をキャンセルしました。');
    }

    public function delivered(Request $request, TerminalOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        if (! $this->orders->delivered($order, $request->user('agent'))) {
            return back()->with('error', TerminalOrders::STALE);
        }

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

    private function validated(Request $request, array $input): array
    {
        $other = ($input['ship'] ?? null) === 'other';

        $data = Validator::make($input, [
            'quantity' => ['required', 'integer', 'min:1', 'max:'.TerminalOrders::MAX_QUANTITY],
            'ship' => ['required', 'in:registered,other'],
            'ship_name' => [$other ? 'required' : 'nullable', 'string', 'max:100'],
            'ship_postal' => [$other ? 'required' : 'nullable', 'string', 'regex:/^\d{3}-?\d{4}$/'],
            'ship_address' => [$other ? 'required' : 'nullable', 'string', 'max:255'],
            'ship_phone' => [$other ? 'required' : 'nullable', 'string', 'max:32', 'regex:/^[0-9+\-() ]{8,}$/'],
        ], [], self::LABELS)->validate();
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
