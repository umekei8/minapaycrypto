<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Mail\WalletCodeMail;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\ExchangeAddress;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Services\Auth\TwoFactorService;
use App\Services\Wallets\AddressValidator;
use App\Services\Wallets\XrplAccountCheck;
use App\Support\Input;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ウォレット管理. A receiving address is registered or changed in three steps:
 * enter it, automatic checks + an e-mailed code, confirm. Every change is audit-logged
 * and every user of the merchant is notified. Only owners may change addresses.
 * Payments already created keep the address they were created with.
 */
class WalletController extends Controller
{
    private const CODE_MINUTES = 15;

    private const MAX_ATTEMPTS = 5;

    private const SESSION = 'wallet_change';

    public function index(Request $request): View
    {
        $merchant = $request->user('merchant')->merchant;
        $wallets = MerchantWallet::where('merchant_id', $merchant->id)->where('status', 'active')->get()->keyBy('currency');
        $ids = MerchantWallet::where('merchant_id', $merchant->id)->pluck('id');
        $history = AuditLog::where('subject_type', 'MerchantWallet')->whereIn('subject_id', $ids)
            ->where('action', 'wallet.registered')->latest('id')->limit(50)->get();

        return view('merchant.wallets.index', [
            'currencies' => $this->currencies($request), 'wallets' => $wallets, 'history' => $history,
            'users' => MerchantUser::where('merchant_id', $merchant->id)->pluck('email', 'id'),
            'canEdit' => $this->isOwner($request),
        ]);
    }

    public function edit(Request $request, string $currency): View
    {
        $c = $this->currency($request, $currency);
        $this->ensureOwner($request);

        return view('merchant.wallets.edit', ['c' => $c,
            'current' => MerchantWallet::activeFor($request->user('merchant')->merchant_id, $c->code)]);
    }

    /** Step 2: checks the address and e-mails a code. */
    public function check(Request $request, string $currency, AddressValidator $validator, XrplAccountCheck $xrpl): RedirectResponse
    {
        $c = $this->currency($request, $currency);
        $this->ensureOwner($request);
        // A wallet address pasted from a phone may carry spaces, line breaks or full-width characters.
        $request->merge(['address' => Input::token((string) $request->input('address')) ?: null]);
        $data = $request->validate([
            'address' => ['required', 'string', 'max:128'],
            'destination_tag' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
        ], [], ['address' => '受取アドレス', 'destination_tag' => '宛先タグ']);
        $address = trim($data['address']);
        $tag = $c->code === 'XRP' && isset($data['destination_tag']) ? (int) $data['destination_tag'] : null;
        $merchantId = $request->user('merchant')->merchant_id;

        if ($error = $validator->error($c->code, $address)) {
            throw ValidationException::withMessages(['address' => $error]);
        }
        $current = MerchantWallet::activeFor($merchantId, $c->code);
        if ($current && strcasecmp($current->address, $address) === 0 && $current->destination_tag === $tag) {
            throw ValidationException::withMessages(['address' => '現在登録されているアドレスと同じです。']);
        }
        // One wallet may serve several merchants (an operator with several stores). Payments to a shared
        // address are told apart across all its merchants (PaymentService::identification), so this is a notice only.
        $shared = MerchantWallet::where('merchant_id', '!=', $merchantId)->where('currency', $c->code)->where('status', 'active')->where('address', $address)->exists();

        $checks = [['アドレスの形式・チェックサム', 'ok', '正しい形式です']];
        if ($shared) {
            $checks[] = ['他の加盟店での登録', 'i', '他の加盟店（店舗）でも登録されているアドレスです。同じ事業者の複数店舗で使う場合は問題ありません。入金は決済ごとに見分けられます'];
        }
        if ($c->code === 'XRP') {
            $state = $xrpl->check($address);
            if ($state === null) {
                $checks[] = ['XRP Ledger 上の状態', 'w', '確認できませんでした（通信エラー）。形式は正しいため登録はできます'];
            } elseif (! $state['exists']) {
                $checks[] = ['XRP Ledger 上の状態', 'w', 'まだ有効化されていないアカウントです。最初の受取額が基本準備金に満たない送金は失敗します'];
            } else {
                $checks[] = ['XRP Ledger 上の状態', 'ok', '有効化済みのアカウントです'];
            }
            if ($state && $state['require_dest_tag'] && $tag === null) {
                throw ValidationException::withMessages(['destination_tag' => 'このアドレスは「宛先タグ必須」に設定されています（取引所の可能性があります）。登録するには、指定された宛先タグを入力してください。']);
            }
            if ($tag !== null) {
                $checks[] = ['宛先タグ', 'w', '固定の宛先タグ '.$tag.' を使います。取引所のアドレスの可能性があります'];
            }
        }

        $checks[] = $this->exchangeCheck($c->code, $address);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $request->session()->put(self::SESSION, [
            'currency' => $c->code, 'address' => $address, 'tag' => $tag, 'checks' => $checks,
            'code' => Hash::make($code), 'expires' => now()->addMinutes(self::CODE_MINUTES)->timestamp, 'attempts' => 0,
        ]);
        $user = $request->user('merchant');
        Mail::to($user->email)->send(new WalletCodeMail($user->name, $c->code, $code, self::CODE_MINUTES));

        return redirect()->route('merchant.wallets.confirm', $c->code);
    }

    public function confirm(Request $request, string $currency): View|RedirectResponse
    {
        $c = $this->currency($request, $currency);
        $this->ensureOwner($request);
        $pending = $this->pending($request, $c->code);
        if (! $pending) {
            return redirect()->route('merchant.wallets.edit', $c->code)->withErrors(['address' => '確認の有効期限が切れました。もう一度アドレスを入力してください。']);
        }

        return view('merchant.wallets.confirm', ['c' => $c, 'pending' => $pending, 'email' => $request->user('merchant')->maskedEmail()]);
    }

    /** Step 3: the code and the two declarations; then the address is live. */
    public function store(Request $request, string $currency, TwoFactorService $notices): RedirectResponse
    {
        $c = $this->currency($request, $currency);
        $this->ensureOwner($request);
        $pending = $this->pending($request, $c->code);
        if (! $pending) {
            return redirect()->route('merchant.wallets.edit', $c->code)->withErrors(['address' => '確認の有効期限が切れました。もう一度アドレスを入力してください。']);
        }
        $request->validate([
            'own_wallet' => ['accepted'], 'understood' => ['accepted'], 'code' => ['required', 'string'],
        ], ['own_wallet.accepted' => '確認にチェックしてください。', 'understood.accepted' => '確認にチェックしてください。'], ['code' => '確認コード']);

        $pending['attempts']++;
        $request->session()->put(self::SESSION, $pending);
        if (! Hash::check(preg_replace('/\D/', '', $request->input('code')), $pending['code'])) {
            if ($pending['attempts'] >= self::MAX_ATTEMPTS) {
                $request->session()->forget(self::SESSION);

                return redirect()->route('merchant.wallets.edit', $c->code)->withErrors(['address' => '確認コードの誤りが続いたため、手続きを中止しました。最初からやり直してください。']);
            }
            throw ValidationException::withMessages(['code' => '確認コードが正しくありません。']);
        }
        $request->session()->forget(self::SESSION);

        $user = $request->user('merchant');
        $wallet = DB::transaction(function () use ($user, $c, $pending) {
            $old = MerchantWallet::where('merchant_id', $user->merchant_id)->where('currency', $c->code)->where('status', 'active')->lockForUpdate()->get();
            MerchantWallet::whereIn('id', $old->pluck('id'))->update(['status' => 'replaced']);
            $wallet = MerchantWallet::create([
                'merchant_id' => $user->merchant_id, 'currency' => $c->code, 'address' => $pending['address'],
                'tag_required' => $pending['tag'] !== null, 'destination_tag' => $pending['tag'], 'verified_at' => now(),
                'checks' => ['items' => $pending['checks'], 'agreed_at' => now()->toIso8601String()],
            ]);
            $before = $old->last();
            AuditLog::record('wallet.registered', $user, $wallet,
                $before ? ['address' => $before->address, 'destination_tag' => $before->destination_tag] : null,
                ['currency' => $c->code, 'address' => $wallet->address, 'destination_tag' => $wallet->destination_tag, 'checks' => $pending['checks']]);

            return $wallet;
        });

        foreach (MerchantUser::where('merchant_id', $user->merchant_id)->where('status', 'active')->get() as $u) {
            $notices->notify($u, '受取ウォレット（'.$c->code.'）の登録・変更');
        }

        return redirect()->route('merchant.wallets.index')->with('status', $c->code.' の受取アドレスを登録しました。次の決済から使われます（端末は次回の設定取得で反映）。');
    }

    /** Known exchange list: a warning only (an address cannot be proven to be an exchange's or not). */
    private function exchangeCheck(string $currency, string $address): array
    {
        if (! ExchangeAddress::exists()) {
            return ['既知の取引所アドレス一覧', 'i', '照合する一覧が未登録です'];
        }

        return ExchangeAddress::match($currency, $address)
            ? ['既知の取引所アドレス一覧', 'w', '取引所のアドレスとして登録されています。お客様の送金が正しく届かないおそれがあります']
            : ['既知の取引所アドレス一覧', 'ok', '該当なし'];
    }

    /** ウォレット詳細: the address, the checks at registration and what it received this month. */
    public function show(Request $request, string $currency): View
    {
        $c = $this->currency($request, $currency);
        $merchantId = $request->user('merchant')->merchant_id;
        $wallet = MerchantWallet::activeFor($merchantId, $c->code);
        abort_unless($wallet, 404);
        $payments = Payment::where('merchant_id', $merchantId)->where('currency', $c->code)->where('pay_to_address', $wallet->address)
            ->whereIn('status', ['confirmed', 'overpaid'])->where('confirmed_at', '>=', now()->startOfMonth());

        return view('merchant.wallets.show', ['c' => $c, 'w' => $wallet, 'canEdit' => $this->isOwner($request),
            'month' => ['count' => (clone $payments)->count(), 'qty' => (clone $payments)->pluck('received_amount')->reduce(fn ($s, $v) => BigDecimal::of($s)->plus($v ?? '0'), BigDecimal::zero()),
                'yen' => (int) (clone $payments)->sum('total_jpy')],
            'recent' => Payment::where('merchant_id', $merchantId)->where('currency', $c->code)->where('pay_to_address', $wallet->address)->latest('id')->limit(30)->get()]);
    }

    private function pending(Request $request, string $currency): ?array
    {
        $p = $request->session()->get(self::SESSION);

        return $p && $p['currency'] === $currency && $p['expires'] > now()->timestamp ? $p : null;
    }

    /** Currencies this merchant may accept, in master order. */
    private function currencies(Request $request)
    {
        $enabled = (array) $request->user('merchant')->merchant->enabled_currencies;

        return Currency::whereIn('code', $enabled)->where('enabled', true)->orderBy('sort')->get();
    }

    private function currency(Request $request, string $code): Currency
    {
        $c = $this->currencies($request)->firstWhere('code', strtoupper($code));
        abort_unless($c, 404);

        return $c;
    }

    private function isOwner(Request $request): bool
    {
        return $request->user('merchant')->role === 'owner';
    }

    private function ensureOwner(Request $request): void
    {
        abort_unless($this->isOwner($request), 403, '受取ウォレットの登録・変更は、オーナー権限のユーザーだけが行えます。');
    }
}
