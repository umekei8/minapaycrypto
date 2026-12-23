<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Concerns\ConfirmsDrafts;
use App\Http\Controllers\Controller;
use App\Models\BusinessCardOrder;
use App\Services\BusinessCards\BusinessCardOrders;
use App\Support\Prefectures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** 名刺発注 (order form with a live preview → confirm → order) and 名刺の注文履歴 in the agent portal. */
class BusinessCardOrderController extends Controller
{
    use ConfirmsDrafts;

    private const DRAFT = 'agent-business-card-order';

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
        // 修正する / Back from the confirm page: the form (and the card preview) show what was entered.
        $this->refillFromDraft($request, self::DRAFT);

        return view('agent.business-cards.shop', ['a' => $a, 'blocked' => (bool) $this->orders->blockers(),
            // Without a prefecture in the registered address, start with the card's address (which the agent can correct).
            'defaultShip' => Prefectures::of($a->address) ? 'registered' : 'card', 'prefectures' => Prefectures::LIST,
            'card' => ['name_ja' => $user->name, 'name_en' => '', 'email' => $user->email, 'company_ja' => $a->company, 'company_en' => '',
                'postal' => (string) $a->postal_code, 'address_ja' => (string) $a->address, 'address_en' => ''],
            'unit' => BusinessCardOrders::UNIT_PRICE, 'shipping' => BusinessCardOrders::SHIPPING_PER_GROUP, 'per' => BusinessCardOrders::BOXES_PER_SHIPPING]);
    }

    /** The form's POST: validate, keep the input as a draft and show the confirm page by GET. */
    public function confirm(Request $request): RedirectResponse
    {
        if ($this->orders->blockers()) {
            return redirect()->route('agent.business-cards.shop');
        }
        $this->putDraft($request, self::DRAFT, $this->validated($request, $request->all()));

        return redirect()->route('agent.business-cards.confirm.show');
    }

    public function review(Request $request): View|RedirectResponse
    {
        if ($this->orders->blockers()) {
            return redirect()->route('agent.business-cards.shop');
        }
        if (! $draft = $this->draft($request, self::DRAFT)) {
            return redirect()->route('agent.business-cards.shop')->with('error', self::DRAFT_EXPIRED);
        }
        try {
            $data = $this->validated($request, $draft['data']);
        } catch (ValidationException $e) {
            return redirect()->route('agent.business-cards.shop')->withInput($draft['data'])->withErrors($e->errors());
        }

        return view('agent.business-cards.confirm', ['token' => $draft['token'], 'card' => $this->card($data), 'shipTo' => $this->shipTo($request, $data),
            'q' => BusinessCardOrders::quote((int) $data['quantity']), 'dueDays' => BusinessCardOrders::DUE_DAYS]);
    }

    /** 修正する on the confirm page: back to the form, filled from the draft (or from a posted form). */
    public function back(Request $request): RedirectResponse
    {
        $to = redirect()->route('agent.business-cards.shop');

        return $request->isMethod('POST') && $request->has('quantity') ? $to->withInput($request->only(array_keys(self::LABELS))) : $to;
    }

    public function store(Request $request): RedirectResponse
    {
        if ($this->orders->blockers()) {
            return redirect()->route('agent.business-cards.shop');
        }
        $placed = 'ご注文を受け付けました。お振込先をご確認のうえ、支払期限までにお振込みください。';
        $token = (string) $request->input('draft', '');
        if ($token === '' && ! $request->has('quantity')) {
            return redirect()->route('agent.business-cards.shop')->with('error', self::DRAFT_EXPIRED);
        }
        if ($token === '') {
            // A direct post of the whole form (no confirm page).
            $data = $this->validated($request, $request->all());
            $order = $this->orders->place($request->user('agent'), (int) $data['quantity'], $this->card($data), $this->shipTo($request, $data));

            return redirect()->route('agent.business-cards.show', $order)->with('status', $placed);
        }
        // 購入を確定する pressed twice (or Back and again): the order placed the first time.
        if ($done = $this->placedFor($request, self::DRAFT, $token)) {
            return redirect()->route('agent.business-cards.show', $done)->with('status', 'このご注文はすでに受け付けています。');
        }
        $draft = $this->draft($request, self::DRAFT);
        if (! $draft || ! hash_equals($draft['token'], $token)) {
            return redirect()->route('agent.business-cards.shop')->with('error', self::DRAFT_EXPIRED);
        }
        try {
            $data = $this->validated($request, $draft['data']);
        } catch (ValidationException $e) {
            return redirect()->route('agent.business-cards.shop')->withInput($draft['data'])->withErrors($e->errors());
        }
        $number = $this->placeOnce($request, self::DRAFT, $token,
            fn () => $this->orders->place($request->user('agent'), (int) $data['quantity'], $this->card($data), $this->shipTo($request, $data))->number);
        $this->forgetDraft($request, self::DRAFT);

        return redirect()->route('agent.business-cards.show', $number)->with('status', $placed);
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
        if (! $this->orders->cancel($cardOrder, '代理店によるキャンセル', $request->user('agent'))) {
            return back()->with('error', BusinessCardOrders::cancelRefusal($cardOrder));
        }

        return back()->with('status', 'ご注文をキャンセルしました。'.($cardOrder->refund_status === 'pending' ? 'ご入金済みの代金は、運営からお振込みで返金します。' : ''));
    }

    private function own(Request $request, BusinessCardOrder $order): void
    {
        abort_unless((int) $order->agent_id === (int) $request->user('agent')->agent_id, 404);
    }

    private function validated(Request $request, array $input): array
    {
        $ship = $input['ship'] ?? null;
        $other = $ship === 'other';
        $data = Validator::make($input, [
            'quantity' => ['required', 'integer', 'min:1', 'max:'.BusinessCardOrders::MAX_QUANTITY],
            'card_name_ja' => ['required', 'string', 'max:40'],
            'card_name_en' => ['required', 'string', 'max:60', self::ASCII],
            'card_email' => ['required', 'string', 'email', 'max:100'],
            'card_company_ja' => ['required', 'string', 'max:60'],
            'card_company_en' => ['required', 'string', 'max:100', self::ASCII],
            'card_postal' => ['required', 'string', 'regex:/^\d{3}-?\d{4}$/'],
            'card_address_ja' => ['required', 'string', 'max:120'],
            'card_address_en' => ['required', 'string', 'max:160', self::ASCII],
            'ship' => ['required', 'in:registered,card,other'],
            'ship_name' => [$other ? 'required' : 'nullable', 'string', 'max:100'],
            'ship_postal' => [$other ? 'required' : 'nullable', 'string', 'regex:/^\d{3}-?\d{4}$/'],
            'ship_address' => [$other ? 'required' : 'nullable', 'string', 'max:255'],
            'ship_phone' => [$other ? 'required' : 'nullable', 'string', 'max:32', 'regex:/^[0-9+\-() ]{8,}$/'],
        ], ['card_name_en.regex' => ':attribute は半角英数字で入力してください。', 'card_company_en.regex' => ':attribute は半角英数字で入力してください。',
            'card_address_en.regex' => ':attribute は半角英数字で入力してください。'], self::LABELS)->validate();
        // Delivery is domestic only: the address must start with a prefecture.
        if (! Prefectures::of($this->shipTo($request, $data)['address'])) {
            throw ValidationException::withMessages(match ($ship) {
                'other' => ['ship_address' => '住所は都道府県名から入力してください（お届けは国内のみです）。'],
                'card' => ['card_address_ja' => '名刺の住所（日本語）を都道府県名から入力してください。配送先にもこの住所を使います（お届けは国内のみです）。'],
                default => ['ship' => '登録住所から都道府県を読み取れません。「名刺に記載の住所に送る」を選んで名刺の住所を都道府県名から入力するか、「別の住所を指定」を選んでください（お届けは国内のみです）。'],
            });
        }
        if ($ship === 'card' && trim((string) $request->user('agent')->agent->phone) === '') {
            throw ValidationException::withMessages(['ship' => '登録の電話番号がないため、名刺の住所には送れません。「別の住所を指定」で電話番号もご入力ください。']);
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
        if ($data['ship'] === 'card') {
            // The address printed on the card, as typed now (so a corrected prefecture is used), with the registered phone.
            $card = $this->card($data);

            return ['name' => trim($card['company_ja'].' '.$card['name_ja'].' 様'), 'postal' => $card['postal'], 'address' => $card['address_ja'], 'phone' => (string) $a->phone];
        }

        return ['name' => $data['ship_name'], 'postal' => preg_replace('/^(\d{3})-?(\d{4})$/', '$1-$2', $data['ship_postal']),
            'address' => $data['ship_address'], 'phone' => $data['ship_phone']];
    }
}
