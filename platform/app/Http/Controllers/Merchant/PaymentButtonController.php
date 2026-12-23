<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\Merchant;
use App\Models\MerchantWallet;
use App\Models\PaymentButton;
use App\Models\PaymentLink;
use App\Services\Merchants\OnlineFees;
use App\Services\Payments\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** HTMLタグ決済 (merchant): fixed-price buttons, their code to paste, and their payments. */
class PaymentButtonController extends Controller
{
    private const LABELS = ['title' => '商品名', 'amount_jpy' => '金額（円）', 'display' => '表示方法', 'return_url' => '支払い後の戻り先URL'];

    public function index(Request $request): View
    {
        $merchant = $request->user('merchant')->merchant;
        $buttons = PaymentButton::where('merchant_id', $merchant->id)->latest('id')
            ->withCount(['payments as month_count' => fn ($q) => $q->whereIn('status', PaymentLink::COMPLETED)->where('confirmed_at', '>=', now()->startOfMonth())])
            ->paginate(30);

        return view('merchant.buttons.index', ['merchant' => $merchant, 'buttons' => $buttons, 'blocker' => $this->blocker($merchant)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user('merchant');
        if ($blocker = $this->blocker($user->merchant)) {
            return back()->with('error', $blocker);
        }
        $button = PaymentButton::create(['number' => PaymentButton::newNumber(), 'merchant_id' => $user->merchant_id, 'created_by' => $user->id] + $this->validated($request));
        AuditLog::record('payment_button.created', $user, $button, null, $button->only(['number', 'title', 'amount_jpy', 'display']));

        return redirect()->route('merchant.buttons.show', $button)->with('status', 'ボタンを作成しました。下のコードを、ボタンを置きたいページに貼り付けてください。');
    }

    public function show(Request $request, PaymentButton $button): View
    {
        $this->own($request, $button);

        return view('merchant.buttons.show', [
            'button' => $button, 'payments' => $button->payments()->latest('id')->limit(30)->get(),
            'quote' => PaymentService::quote($button->amount_jpy, $button->merchant->fee_payer),
        ]);
    }

    public function update(Request $request, PaymentButton $button): RedirectResponse
    {
        $this->own($request, $button);
        $data = $this->validated($request);
        $before = $button->only(array_keys($data));
        $button->update($data);
        AuditLog::record('payment_button.updated', $request->user('merchant'), $button, $before, $button->only(array_keys($data)));

        return back()->with('status', '保存しました。貼り付け済みのコードはそのままで、新しい内容が使われます。');
    }

    public function toggle(Request $request, PaymentButton $button): RedirectResponse
    {
        $this->own($request, $button);
        $stop = $button->disabled_at === null;
        if (! $stop && ($blocker = $this->blocker($button->merchant))) {
            return back()->with('error', $blocker);
        }
        $button->update(['disabled_at' => $stop ? now() : null]);
        AuditLog::record($stop ? 'payment_button.disabled' : 'payment_button.enabled', $request->user('merchant'), $button);

        return back()->with('status', $stop ? 'ボタンを停止しました。お客様が押すと「お支払いいただけません」と表示されます。' : 'ボタンを再開しました。');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'amount_jpy' => ['required', 'integer', 'min:1', 'max:'.PaymentService::MAX_AMOUNT_JPY],
            'display' => ['required', Rule::in(array_keys(PaymentButton::DISPLAYS))],
            'return_url' => ['nullable', 'url:https', 'max:500'],
        ], ['return_url.url' => '戻り先URLは https:// で始まるURLを入力してください。'], self::LABELS);
    }

    private function blocker(Merchant $merchant): ?string
    {
        if (! $merchant->isActive()) {
            return '加盟店が停止中のため、ボタンを作成できません。';
        }
        if (! $merchant->usesOnline()) {
            return 'オンライン決済のご利用がない契約です。ご利用をご希望の場合は、サポートまでお問い合わせください。';
        }
        if ($merchant->liveBlocked()) {
            return OnlineFees::PORTAL_MESSAGE;
        }
        $payable = Currency::where('enabled', true)->whereIn('code', $merchant->enabled_currencies ?? [])->pluck('code')
            ->filter(fn ($c) => MerchantWallet::activeFor($merchant->id, $c) !== null);

        return $payable->isEmpty() ? '受取ウォレットが登録されていないため、ボタンを作成できません。先に「ウォレット管理」で登録してください。' : null;
    }

    private function own(Request $request, PaymentButton $button): void
    {
        abort_unless($button->merchant_id === $request->user('merchant')->merchant_id, 404);
    }
}
