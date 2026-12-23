<?php

namespace App\Http\Controllers\Terminal;

use App\Http\Api\NotBoolean;
use App\Http\Middleware\AuthenticateTerminal;
use App\Http\Presenters\PaymentPresenter;
use App\Models\AppRelease;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\Merchant;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\Terminal;
use App\Models\TerminalActivationKey;
use App\Models\TerminalToken;
use App\Services\Payments\PaymentMonitor;
use App\Services\Payments\PaymentService;
use App\Services\Rates\RateService;
use App\Support\ExactId;
use App\Support\LoginInput;
use App\Support\Portal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Terminal API (/terminal/v1, internal to the Android app). The server decides amounts,
 * tails, tags, references and the rate lock; the terminal shows and prints.
 */
class TerminalApiController
{
    private const ACTIVATION_FAILED = 'アクティベートキー、ログインID、パスワードのいずれかが正しくないか、キーが使用済み・有効期限（24時間）切れです。';

    public function activate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'activation_key' => ['required', 'string', 'max:32'], 'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'], 'serial' => ['required', 'string', 'max:64'],
            'app_version' => ['nullable', 'string', 'max:32'],
        ]);
        // Typed on the device's keyboard: full-width letters, ー for "-", spaces and lower case are what was meant.
        $data['activation_key'] = self::activationKey($data['activation_key']);
        $key = TerminalActivationKey::findUsable($data['activation_key']);
        $user = Portal::Merchant->findUser($data['login']);
        $plain = LoginInput::password($data['password']);
        $passwordOk = $user && (Hash::check($data['password'], $user->password)
            || ($plain !== '' && $plain !== $data['password'] && Hash::check($plain, $user->password)));
        $why = match (true) {
            ! $passwordOk => 'bad_login',
            ! $user->canLogIn() => 'login_disabled',
            ! $key => TerminalActivationKey::whyUnusable($data['activation_key']),
            (int) $user->merchant_id !== (int) $key->merchant_id => 'other_merchant',
            default => null,
        };
        // One message for every mismatch, so the endpoint does not reveal which part was wrong;
        // the reason is kept for the merchant's terminal page and the operator.
        if ($why) {
            $this->activationFailed($why, $key ?? ($why === 'bad_login' ? null : $user), $data);

            return AuthenticateTerminal::error('activation_failed', self::ACTIVATION_FAILED, 422);
        }
        $existing = Terminal::where('serial', $data['serial'])->first();
        if ($existing?->status === 'retired') {
            $this->activationFailed('terminal_retired', $key, $data);

            return AuthenticateTerminal::error('terminal_retired', 'この端末は使用できません（廃棄済み）。運営にお問い合わせください。', 409);
        }
        if ($existing && $existing->merchant_id && (int) $existing->merchant_id !== (int) $key->merchant_id && $existing->status === 'active') {
            $this->activationFailed('terminal_in_use', $key, $data);

            return AuthenticateTerminal::error('terminal_in_use', 'この端末は別の加盟店で使用中です。運営にお問い合わせください。', 409);
        }

        [$terminal, $token] = DB::transaction(function () use ($existing, $data, $key, $user) {
            // Claim the key atomically: two activations racing with one key cannot both succeed.
            if (! TerminalActivationKey::whereKey($key->id)->whereNull('used_at')->update(['used_at' => now()])) {
                return [null, null];
            }
            $terminal = $existing ?? new Terminal(['serial' => $data['serial'], 'device_no' => Terminal::nextDeviceNo()]);
            $terminal->fill(['merchant_id' => $key->merchant_id, 'status' => 'active', 'activated_at' => now(),
                'app_version' => $data['app_version'] ?? $terminal->app_version])->save();
            TerminalToken::where('terminal_id', $terminal->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $key->forceFill(['used_terminal_id' => $terminal->id, 'used_at' => now()])->save();
            AuditLog::record('terminal.activated', $user, $terminal, null, ['serial' => $terminal->serial]);

            return [$terminal, TerminalToken::issue($terminal)];
        });
        if (! $terminal) {
            $this->activationFailed('key_used', $key, $data);

            return AuthenticateTerminal::error('activation_failed', self::ACTIVATION_FAILED, 422);
        }

        return response()->json(['token' => $token, 'config' => $this->configFor($terminal->fresh())], 201);
    }

    /** "act ｂｃｄｅ ーfghj", "ACTBCDEFGHJ" and the like as the ACT-XXXX-XXXX key they stand for; anything else as typed. */
    private static function activationKey(string $typed): string
    {
        $k = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', LoginInput::id($typed)));

        return preg_match('/^ACT([A-Z0-9]{4})([A-Z0-9]{4})$/', $k, $m) ? "ACT-{$m[1]}-{$m[2]}" : $typed;
    }

    /**
     * Records a failed activation against the merchant the key (or the valid login) belongs to.
     * Neither the login nor the password nor the key is stored.
     */
    private function activationFailed(string $why, ?object $owner, array $data): void
    {
        $merchant = $owner ? Merchant::find($owner->merchant_id) : null;
        AuditLog::record('terminal.activation_failed', null, $merchant, null,
            ['why' => $why, 'serial' => $data['serial'], 'app_version' => $data['app_version'] ?? null]);
    }

    public function config(Request $request): JsonResponse
    {
        return response()->json($this->configFor($this->terminal($request)));
    }

    public function rates(Request $request, RateService $rates): JsonResponse
    {
        $out = [];
        foreach ($this->currencies($this->terminal($request)) as $c) {
            $r = $rates->current($c->code);
            $out[$c->code] = $r ? ['rate_jpy' => $r['rate'], 'sources' => $r['sources']] : null;
        }

        return response()->json(['object' => 'rate_set', 'base' => 'JPY', 'rates' => $out, 'as_of' => now()->setTimezone('Asia/Tokyo')->toIso8601String()]);
    }

    /**
     * Live preview for the amount screen: the fee a customer pays (if any), the total and an
     * estimated amount per currency. Nothing is stored; the payment fixes the real figures.
     */
    public function quote(Request $request, RateService $rates): JsonResponse
    {
        $data = $request->validate(['amount_jpy' => ['required', 'integer', 'min:1', 'max:'.PaymentService::MAX_AMOUNT_JPY]]);
        $terminal = $this->terminal($request);
        $q = PaymentService::quote((int) $data['amount_jpy'], $terminal->merchant->fee_payer);
        $out = [];
        foreach ($this->currencies($terminal) as $c) {
            $r = $rates->current($c->code);
            $out[$c->code] = $r ? [
                'rate_jpy' => PaymentPresenter::trim((string) PaymentService::appliedRate($r['rate'])->toScale(2, RoundingMode::HalfUp)),
                'crypto_amount' => PaymentService::estimate($q['total_jpy'], $r['rate'], $c->decimals),
            ] : null;
        }

        return response()->json([
            'object' => 'quote', 'amount_jpy' => (int) $data['amount_jpy'],
            'platform_fee' => ['payer' => $terminal->merchant->fee_payer, 'amount_jpy' => $q['fee_jpy']],
            'total_jpy' => $q['total_jpy'], 'currencies' => $out,
        ]);
    }

    public function store(Request $request, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'amount_jpy' => ['required', 'integer', new NotBoolean], 'currency' => ['required', 'string', 'max:10'],
            'description' => ['nullable', 'string', 'max:255'], 'order_id' => ['nullable', 'string', 'max:64'],
            'locale' => ['nullable', 'in:ja,en'],   // language of the customer display (older apps send none)
        ]);
        $locale = $data['locale'] ?? 'ja';
        unset($data['locale']);
        $terminal = $this->terminal($request);
        // One transaction: a currency that cannot be priced (no wallet, no rate) leaves no half-made payment.
        $p = DB::transaction(function () use ($payments, $terminal, $data, $locale) {
            $p = $payments->create($terminal->merchant, $data, 'terminal', $terminal->id);
            $p->forceFill(['locale' => $locale])->saveQuietly();

            return $p;
        });

        return response()->json(PaymentPresenter::present($p), 201);
    }

    /** Fast path: while the terminal polls, the chain is checked at most every few seconds. */
    public function show(Request $request, string $id, PaymentMonitor $monitor): JsonResponse
    {
        $p = $this->payment($request, $id);
        $p = $monitor->check($p, 'terminal', config('chains.on_demand_interval'));

        return response()->json(PaymentPresenter::present($p));
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['starting_after' => ['nullable', 'string', 'max:64']]);
        $limit = min(max((int) $request->query('limit', 20), 1), 100);
        $mine = fn () => Payment::where('terminal_id', $this->terminal($request)->id);
        $q = $mine()->orderByDesc('id');
        if ($after = $request->query('starting_after')) {
            // The cursor must be one of this terminal's payments (another's id gives an empty page).
            $q->where('id', '<', $mine()->where('public_id', (string) $after)->value('id') ?? 0);
        }
        $rows = $q->limit($limit + 1)->get();

        return response()->json([
            'object' => 'list',
            'data' => $rows->take($limit)->map(fn ($p) => PaymentPresenter::present($p, false))->values(),
            'has_more' => $rows->count() > $limit,
        ]);
    }

    public function cancel(Request $request, string $id, PaymentService $payments): JsonResponse
    {
        return response()->json(PaymentPresenter::present($payments->cancel($this->payment($request, $id), 'terminal')));
    }

    /** The newest app version on offer; the app compares the code with its own and never goes back. */
    public function appUpdate(): JsonResponse
    {
        $r = AppRelease::latest();

        return response()->json(['object' => 'app_release', 'latest' => $r ? [
            'version_name' => $r->version_name, 'version_code' => $r->version_code, 'size' => $r->size, 'sha256' => $r->sha256,
            'notes' => $r->notes, 'published_at' => $r->created_at->setTimezone('Asia/Tokyo')->toIso8601String(),
            'download_path' => 'app-update/'.$r->version_code.'/apk',
        ] : null]);
    }

    public function appDownload(int $code)
    {
        $r = AppRelease::where('status', 'active')->where('version_code', $code)->firstOrFail();

        return Storage::disk('local')->download($r->path, "minapay-terminal-{$r->version_code}.apk",
            ['Content-Type' => 'application/vnd.android.package-archive']);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $data = $request->validate(['app_version' => ['nullable', 'string', 'max:32'], 'status' => ['nullable', 'array']]);
        $terminal = $this->terminal($request);
        $terminal->forceFill(['last_heartbeat_at' => now(), 'app_version' => $data['app_version'] ?? $terminal->app_version,
            'last_status' => $data['status'] ?? $terminal->last_status])->save();

        return response()->json(['ok' => true, 'server_time' => now()->setTimezone('Asia/Tokyo')->toIso8601String()]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->attributes->get('terminal_token')->forceFill(['revoked_at' => now()])->save();

        return response()->json(['ok' => true]);
    }

    private function terminal(Request $request): Terminal
    {
        return $request->attributes->get('terminal');
    }

    private function payment(Request $request, string $id): Payment
    {
        return ExactId::check(Payment::where('public_id', $id)->where('terminal_id', $this->terminal($request)->id)->first(), $id) ?? abort(404);
    }

    /** Currencies the terminal can take: enabled in the master and for the merchant, with a wallet. */
    private function currencies(Terminal $terminal)
    {
        $wallets = MerchantWallet::where('merchant_id', $terminal->merchant_id)->where('status', 'active')->pluck('currency')->all();

        return Currency::where('enabled', true)->whereIn('code', $terminal->merchant->enabled_currencies ?? [])
            ->whereIn('code', $wallets)->orderBy('sort')->get();
    }

    private function configFor(Terminal $terminal): array
    {
        $m = $terminal->merchant;

        return [
            'terminal' => ['device_no' => $terminal->device_no, 'serial' => $terminal->serial,
                'receipt_name' => $terminal->receipt_name ?: $m->store_name],
            'merchant' => ['code' => $m->code, 'store_name' => $m->store_name, 'address' => $m->address, 'phone' => $m->phone],
            'mode' => $m->payment_mode,
            'platform_fee_payer' => $m->fee_payer,
            'currencies' => $this->currencies($terminal)->map(function (Currency $c) use ($m) {
                $w = MerchantWallet::activeFor($m->id, $c->code);

                return ['code' => $c->code, 'name' => $c->name, 'network' => $c->network, 'decimals' => $c->decimals,
                    'required_confirmations' => $c->requiredConfirmations($m->payment_mode),
                    'wallet' => array_filter(['address' => $w->address, 'destination_tag' => $w->tag_required ? $w->destination_tag : null], fn ($v) => $v !== null)];
            })->values(),
        ];
    }
}
