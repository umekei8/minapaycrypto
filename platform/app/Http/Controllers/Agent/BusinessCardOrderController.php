<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\BusinessCardOrder;
use App\Services\BusinessCards\BusinessCardOrders;
use App\Support\Prefectures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** 名刺発注 (order form with a live preview → confirm → order) and 名刺の注文履歴 in the agent portal. */
class BusinessCardOrderController extends Controller
{
    /** Request field => label (card fields carry a "card_" prefix in the form). */
    private const LABELS = ['quantity' => '発注数', 'ship' => '配送先', 'ship_name' => '配送先の宛名', 'ship_postal' => '配送先の郵便番号',
        'ship_address' => '配送先の住所', 'ship_phone' => '配送先の電話番号', 'card_name_ja' => '名前（日本語）', 'card_name_en' => '名前（英語）',
        'card_email' => 'メール', 'card_company_ja' => '会社名（日本語）', 'card_company_en' => '会社名（英語）', 'card_postal' => '郵便番号',
        'card_address_ja' => '住所（日本語）', 'card_address_en' => '住所（英語）'];

    /** Half-width letters, digits, spaces and common punctuation, for the English side of the card. */
    private const ASCII = 'regex:/^[\x20-\x7E]+$/';

    public function __construct(private BusinessCardOrders $orders) {}

    public function shop(Request $request): View
    {
        $user = $request->user('agent');
        $a = $user->agent;

        return view('agent.business-cards.shop', ['a' => $a, 'blocked' => (bool) $this->orders->blockers(),
            'card' => ['name_ja' => $user->name, 'name_en' => '', 'email' => $user->email, 'company_ja' => $a->company, 'company_en' => '',
                'postal' => (string) $a->postal_code, 'address_ja' => (string) $a->address, 'address_en' => ''],
            'unit' => BusinessCardOrders::UNIT_PRICE, 'shipping' => BusinessCardOrders::SHIPPING_PER_GROUP, 'per' => BusinessCardOrders::BOXES_PER_SHIPPING]);
    }

    public function confirm(Request $request): View|RedirectResponse
    {
        if ($this->orders->blockers()) {
            return redirect()->route('agent.business-cards.shop');
        }
        $data = $this->validated($request);

        return view('agent.business-cards.confirm', ['data' => $data, 'card' => $this->card($data), 'shipTo' => $this->shipTo($request, $data),
            'q' => BusinessCardOrders::quote((int) $data['quantity']), 'dueDays' => BusinessCardOrders::DUE_DAYS]);
    }

    /** 修正する on the confirm page: back to the form with what was entered. */
    public function back(Request $request): RedirectResponse
    {
        return redirect()->route('agent.business-cards.shop')->withInput($request->only(array_keys(self::LABELS)));
    }

    public function store(Request $request): RedirectResponse
    {
        if ($this->orders->blockers()) {
            return redirect()->route('agent.business-cards.shop');
        }
        $data = $this->validated($request);
        $order = $this->orders->place($request->user('agent'), (int) $data['quantity'], $this->card($data), $this->shipTo($request, $data));

        return redirect()->route('agent.business-cards.show', $order)->with('status', 'ご注文を受け付けました。お振込先をご確認のうえ、支払期限までにお振込みください。');
    }

    public function index(Request $request): View
    {
        $agentId = $request->user('agent')->agent_id;

        return view('agent.business-cards.index', ['orders' => BusinessCardOrder::where('agent_id', $agentId)->orderByDesc('id')->simplePaginate(50)]);
    }

    public function show(Request $request, BusinessCardOrder $cardOrder): View
    {
        $this->own($request, $cardOrder);

        return view('agent.business-cards.show', ['o' => $cardOrder->load('agent')]);
    }

    public function cancel(Request $request, BusinessCardOrder $cardOrder): RedirectResponse
    {
        $this->own($request, $cardOrder);
        abort_unless($this->orders->cancel($cardOrder, '代理店によるキャンセル', $request->user('agent'), ['unpaid']), 409);

        return back()->with('status', 'ご注文をキャンセルしました。');
    }

    private function own(Request $request, BusinessCardOrder $order): void
    {
        abort_unless((int) $order->agent_id === (int) $request->user('agent')->agent_id, 404);
    }

    private function validated(Request $request): array
    {
        $other = $request->input('ship') === 'other';
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:'.BusinessCardOrders::MAX_QUANTITY],
            'card_name_ja' => ['required', 'string', 'max:40'],
            'card_name_en' => ['required', 'string', 'max:60', self::ASCII],
            'card_email' => ['required', 'string', 'email', 'max:100'],
            'card_company_ja' => ['required', 'string', 'max:60'],
            'card_company_en' => ['required', 'string', 'max:100', self::ASCII],
            'card_postal' => ['required', 'string', 'regex:/^\d{3}-?\d{4}$/'],
            'card_address_ja' => ['required', 'string', 'max:120'],
            'card_address_en' => ['required', 'string', 'max:160', self::ASCII],
            'ship' => ['required', 'in:registered,other'],
            'ship_name' => [$other ? 'required' : 'nullable', 'string', 'max:100'],
            'ship_postal' => [$other ? 'required' : 'nullable', 'string', 'regex:/^\d{3}-?\d{4}$/'],
            'ship_address' => [$other ? 'required' : 'nullable', 'string', 'max:255'],
            'ship_phone' => [$other ? 'required' : 'nullable', 'string', 'max:32', 'regex:/^[0-9+\-() ]{8,}$/'],
        ], ['card_name_en.regex' => ':attribute は半角英数字で入力してください。', 'card_company_en.regex' => ':attribute は半角英数字で入力してください。',
            'card_address_en.regex' => ':attribute は半角英数字で入力してください。'], self::LABELS);
        // Delivery is domestic only.
        if (! Prefectures::of($this->shipTo($request, $data)['address'])) {
            throw ValidationException::withMessages([$other ? 'ship_address' : 'ship' => $other
                ? '住所は都道府県名から入力してください（お届けは国内のみです）。'
                : '登録住所から都道府県を読み取れません。「別の住所を指定」で都道府県名から入力するか、運営に登録住所の修正をご依頼ください（お届けは国内のみです）。']);
        }

        return $data;
    }

    /** The card content from the validated input, keyed like BusinessCardOrder::CARD_FIELDS. */
    private function card(array $data): array
    {
        $card = [];
        foreach (array_keys(BusinessCardOrder::CARD_FIELDS) as $k) {
            $card[$k] = trim((string) $data['card_'.$k]);
        }
        $card['postal'] = preg_replace('/^(\d{3})-?(\d{4})$/', '$1-$2', $card['postal']);

        return $card;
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
