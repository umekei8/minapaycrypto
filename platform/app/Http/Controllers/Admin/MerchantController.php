<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\MerchantApplicationController;
use App\Mail\ApplicationMail;
use App\Mail\LoginEmailChangedMail;
use App\Mail\MerchantStatusMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\MerchantCashback;
use App\Models\MerchantChangeRequest;
use App\Models\MerchantInitialFee;
use App\Models\MerchantUser;
use App\Models\MerchantWallet;
use App\Models\Payment;
use App\Models\RegistrationDocument;
use App\Models\TerminalShipment;
use App\Models\TermsVersion;
use App\Services\Auth\Invitations;
use App\Services\Merchants\Onboarding;
use App\Services\Merchants\OnlineFees;
use App\Support\BankAccount;
use App\Support\Csv;
use App\Support\IdentityDocuments;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * 加盟店管理 and 加盟店の代理登録. Until the application / review flow exists, the
 * operator registers a merchant here after checking it off-line; the merchant is
 * active at once and its owner gets the password-setup e-mail.
 */
class MerchantController extends Controller
{
    private const LABELS = [
        'business_type' => '法人／個人', 'company' => '会社名・屋号', 'store_name' => '店舗名', 'industry' => '業種',
        'usage' => 'ご利用方法', 'representative' => '代表者名', 'email' => 'メールアドレス', 'phone' => '電話番号',
        'postal_code' => '郵便番号', 'address' => '住所', 'website' => 'WebサイトURL', 'agent_code' => '紹介代理店コード',
        'payment_mode' => '決済モード', 'fee_payer' => '利用料の負担', 'enabled_currencies' => '利用する通貨', 'allowed_currencies' => '個別に許可する通貨', 'consent' => '規約への同意', ...BankAccount::LABELS,
    ];

    public function __construct(private Invitations $invitations, private Onboarding $onboarding) {}

    public function index(Request $request): View
    {
        $f = $this->listFilters($request);
        $merchants = $this->listQuery($f)->with('agent')->orderBy('code')->simplePaginate(50)->withQueryString();
        $monthCounts = Payment::whereIn('merchant_id', $merchants->pluck('id'))->where('confirmed_at', '>=', now()->startOfMonth())
            ->whereIn('status', ['confirmed', 'overpaid'])->toBase()->selectRaw('merchant_id, count(*) as n')->groupBy('merchant_id')->pluck('n', 'merchant_id');

        return view('admin.merchants.index', [
            'merchants' => $merchants, 'f' => $f, 'status' => $f['status'], 'q' => $f['q'], 'monthCounts' => $monthCounts,
            'counts' => $this->listQuery(['status' => null] + $f)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'canEdit' => $request->user('admin')->hasRole('super', 'admin', 'reviewer'),
        ]);
    }

    /** The list as CSV (no bank account; contact details are for the operator's own use). */
    public function csv(Request $request): StreamedResponse
    {
        $f = $this->listFilters($request);
        AuditLog::record('merchants.exported', $request->user('admin'), null, null, array_filter($f));
        $q = $this->listQuery($f)->with('agent:id,code');

        return Csv::download('merchants', ['加盟店コード', '店舗名', '会社名・屋号', '法人／個人', '業種', 'ご利用方法', '代表者', 'メール', '電話番号', '郵便番号', '住所',
            'ウェブサイト', '紹介代理店', '決済モード', '利用料の負担', '使う通貨', '状態', '停止理由', '登録日', '今月の完了件数',
            'オンライン月額の開始日', 'オンライン月額の終了日', '本番決済（初期費用）'], function ($write) use ($q) {
                $q->orderBy('code')->chunkById(500, function ($rows) use ($write) {
                    $counts = Payment::whereIn('merchant_id', $rows->pluck('id'))->where('confirmed_at', '>=', now()->startOfMonth())
                        ->whereIn('status', ['confirmed', 'overpaid'])->toBase()->selectRaw('merchant_id, count(*) as n')->groupBy('merchant_id')->pluck('n', 'merchant_id');
                    foreach ($rows as $m) {
                        $write([$m->code, $m->store_name, $m->company, Merchant::BUSINESS_TYPES[$m->business_type] ?? $m->business_type,
                            Merchant::INDUSTRIES[$m->industry] ?? $m->industry, Merchant::USAGES[$m->usage] ?? $m->usage, $m->representative,
                            $m->email, $m->phone, $m->postal_code, $m->address, $m->website, $m->agent?->code,
                            Merchant::PAYMENT_MODES[$m->payment_mode] ?? $m->payment_mode, Merchant::FEE_PAYERS[$m->fee_payer] ?? $m->fee_payer,
                            implode(' ', (array) $m->enabled_currencies), Merchant::STATUS[$m->status][0] ?? $m->status, $m->suspend_reason,
                            $m->created_at->format('Y-m-d'), (int) ($counts[$m->id] ?? 0),
                            $m->online_fees_from?->format('Y-m-d'), $m->online_fees_until?->format('Y-m-d'), $m->liveBlocked() ? '初期費用の入金待ち' : '']);
                    }
                });
            });
    }

    private function listFilters(Request $request): array
    {
        $pick = fn (string $k, array $allowed) => array_key_exists((string) $request->query($k), $allowed) ? $request->query($k) : null;

        return [
            'status' => in_array($request->query('status'), ['active', 'suspended', 'terminated'], true) ? $request->query('status') : null,
            'q' => trim((string) $request->query('q')),
            'industry' => $pick('industry', Merchant::INDUSTRIES), 'usage' => $pick('usage', Merchant::USAGES),
            'business_type' => $pick('business_type', Merchant::BUSINESS_TYPES),
            'agent' => Input::partnerCode((string) $request->query('agent')) ?: null,
            'live' => $request->query('live') === 'blocked' ? 'blocked' : null,   // waiting for the online initial fee
        ];
    }

    private function listQuery(array $f)
    {
        $q = $f['q'];

        return Merchant::query()
            ->when($f['status'], fn ($w, $v) => $w->where('status', $v))
            ->when($f['industry'], fn ($w, $v) => $w->where('industry', $v))
            ->when($f['usage'], fn ($w, $v) => $w->where('usage', $v))
            ->when($f['business_type'], fn ($w, $v) => $w->where('business_type', $v))
            ->when($f['live'] ?? null, fn ($w) => $w->where('online_initial_fee_pending', true))
            ->when($f['agent'], fn ($w, $v) => $v === 'NONE' ? $w->whereNull('agent_id') : $w->whereIn('agent_id', Agent::where('code', $v)->select('id')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('code', Input::partnerCode($q))
                ->orWhere('store_name', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('company', 'like', '%'.addcslashes($q, '%_\\').'%')));
    }

    public function create(): View
    {
        return view('admin.merchants.form', ['m' => new Merchant(['enabled_currencies' => $this->allCurrencies()]), 'currencies' => $this->currencies(), 'restricted' => $this->restricted()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(true) + IdentityDocuments::rules() + [
            'terminal_count' => ['nullable', 'integer', 'min:1', 'max:50'],
            'monthly_volume' => ['nullable', Rule::in(array_keys(MerchantApplication::VOLUMES))],
        ], [], self::LABELS + IdentityDocuments::LABELS + ['terminal_count' => '端末の台数', 'monthly_volume' => '月間の想定決済額']);
        $terms = TermsVersion::current('merchant');
        if (! $terms) {
            return back()->withInput()->withErrors(['consent' => '加盟店規約が登録されていないため、代理入力できません。先に「規約の管理」で登録してください。']);
        }
        $admin = $request->user('admin');
        $attrs = $this->attributes($data);
        $stored = [];
        try {
            $app = DB::transaction(function () use ($attrs, $data, $terms, $admin, $request, &$stored) {
                $app = MerchantApplication::create(collect($attrs)->only(['business_type', 'company', 'store_name', 'industry', 'usage',
                    'representative', 'email', 'phone', 'postal_code', 'address', 'website', 'agent_id'])->all() + [
                        'public_id' => MerchantApplication::nextId(), 'source' => 'proxy', 'created_by' => $admin->id,
                        'monthly_volume' => $data['monthly_volume'] ?? null,
                        'terminal_count' => $attrs['usage'] === 'online' ? null : (int) ($data['terminal_count'] ?? 1),
                        'proxy_settings' => collect($attrs)->only(['payment_mode', 'fee_payer', 'enabled_currencies', 'allowed_currencies', 'bank_account'])->all(),
                        'terms_version_id' => $terms->id, 'terms_agreed_at' => now(), 'ip' => $request->ip(), 'submitted_at' => now(),
                    ]);
                foreach (array_keys(IdentityDocuments::KINDS) as $kind) {
                    if ($file = $request->file($kind)) {
                        $stored[] = MerchantApplicationController::storeDocument($app, $kind, $file, $kind === 'registration' ? null : $data['id_type']);
                    }
                }
                AuditLog::record('application.proxy_submitted', $admin, $app, null, ['terms_version' => $terms->version]);

                return $app;
            });
        } catch (Throwable $e) {
            foreach ($stored as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
        try {
            Mail::to($app->email)->send(new ApplicationMail($app, 'received'));
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.reviews.show', $app)->with('status', "申込 {$app->public_id} として受け付けました。書類確認・審査を経て、承認時にアカウントを発行します。");
    }

    public function show(Request $request, Merchant $merchant): View
    {
        $month = Payment::where('merchant_id', $merchant->id)->where('confirmed_at', '>=', now()->startOfMonth())
            ->whereIn('status', ['confirmed', 'overpaid'])->get()->groupBy('currency');

        return view('admin.merchants.show', [
            'm' => $merchant, 'month' => $month,
            'users' => $merchant->users()->orderBy('id')->get(),
            'wallets' => MerchantWallet::where('merchant_id', $merchant->id)->where('status', 'active')->get()->keyBy('currency'),
            'terminals' => $merchant->terminals()->orderBy('device_no')->get(),
            'shipments' => TerminalShipment::where('merchant_id', $merchant->id)->where('status', 'requested')->orderBy('id')->get(),
            'payments' => Payment::where('merchant_id', $merchant->id)->latest('id')->limit(10)->get(),
            'logs' => AuditLog::where('subject_type', 'Merchant')->where('subject_id', $merchant->id)->latest('id')->limit(30)->get(),
            'admins' => AdminUser::pluck('name', 'id'),
            'canEdit' => $request->user('admin')->hasRole('super', 'admin', 'reviewer'),
            'documents' => RegistrationDocument::where('merchant_id', $merchant->id)->orderBy('id')->get(),
            'applicationDocs' => MerchantApplication::where('merchant_id', $merchant->id)->with('documents')->get()
                ->flatMap(fn ($app) => $app->documents->map(fn ($d) => ['label' => $d->label(), 'name' => $d->original_name,
                    'url' => route('admin.reviews.document', [$app, $d]), 'source' => $app->public_id])),
            'canSuspend' => $request->user('admin')->hasRole('super', 'admin'),
            'feeInvoices' => FeeInvoice::where('merchant_id', $merchant->id)->orderByDesc('period')->limit(24)->get(),
            'cashbacks' => MerchantCashback::where('merchant_id', $merchant->id)->orderByDesc('period')->limit(24)->get(),
            'changes' => MerchantChangeRequest::where('merchant_id', $merchant->id)->orderByDesc('id')->limit(50)->get(),
            'initialFees' => MerchantInitialFee::where('merchant_id', $merchant->id)->orderByDesc('id')->get(),
            'canBill' => $request->user('admin')->hasRole('super', 'admin', 'accounting'),
        ]);
    }

    public function edit(Merchant $merchant): View
    {
        return view('admin.merchants.form', ['m' => $merchant, 'currencies' => $this->currencies(), 'restricted' => $this->restricted()]);
    }

    public function update(Request $request, Merchant $merchant): RedirectResponse
    {
        $data = $request->validate($this->rules(false), [], self::LABELS);
        $new = $this->attributes($data, $merchant);
        $before = $merchant->only(array_keys($new));
        $merchant->update($new);
        app(OnlineFees::class)->usageChanged($merchant, $before['usage'] ?? null, $merchant->usage, $request->user('admin'));
        $after = $merchant->fresh()->only(array_keys($new));
        $changed = array_keys(array_filter($after, fn ($v, $k) => $v != $before[$k], ARRAY_FILTER_USE_BOTH));
        if ($changed) {
            // The payout account is logged by name only, never its details.
            $values = fn (array $a) => array_intersect_key(array_diff_key($a, ['bank_account' => 1]), array_flip($changed))
                + (in_array('bank_account', $changed, true) ? ['bank_account' => '（変更あり）'] : []);
            AuditLog::record('merchant.updated', $request->user('admin'), $merchant, $values($before), $values($after));
        }

        return redirect()->route('admin.merchants.show', $merchant)->with('status', $changed ? '加盟店情報を更新しました。' : '変更はありませんでした。');
    }

    public function suspend(Request $request, Merchant $merchant): RedirectResponse
    {
        return $this->setStatus($request, $merchant, 'suspended');
    }

    public function resume(Request $request, Merchant $merchant): RedirectResponse
    {
        return $this->setStatus($request, $merchant, 'active');
    }

    public function resendInvitation(Request $request, Merchant $merchant, MerchantUser $user): RedirectResponse
    {
        abort_unless((int) $user->merchant_id === (int) $merchant->id, 404);
        $this->invitations->send($user);
        AuditLog::record('merchant.invitation_resent', $request->user('admin'), $merchant, null, ['email' => $user->email]);

        return back()->with('status', $user->email.' にパスワード設定の案内メールを再送しました。');
    }

    /**
     * Changes a user's login email for a merchant that cannot do it itself (e.g. the old mailbox is gone).
     * The address must not be any merchant user's login or an open application's; the previous address is
     * freed, so it can be given to another account. Both addresses are told; the password stays.
     */
    public function changeEmail(Request $request, Merchant $merchant, MerchantUser $user): RedirectResponse
    {
        abort_unless((int) $user->merchant_id === (int) $merchant->id, 404);
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', function ($a, $v, $fail) use ($user) {
                if ($v === $user->email) {
                    $fail('今のメールアドレスと同じです。');
                } elseif (MerchantUser::where('email', $v)->exists()) {
                    $fail('このメールアドレスは、すでに加盟店のログインに使われています。');
                } elseif (MerchantApplication::where('email', $v)->whereIn('status', MerchantApplication::OPEN)->exists()) {
                    $fail('このメールアドレスの申込が審査中です。「審査・変更申請」から確認してください。');
                }
            }],
            'reason' => ['required', 'string', 'max:255'],
        ], [], ['email' => '新しいメールアドレス', 'reason' => '変更の理由']);
        $old = $user->email;
        $user->forceFill(['email' => $data['email'], 'remember_token' => null])->save();
        AuditLog::record('merchant.login_email_changed', $request->user('admin'), $merchant, ['email' => $old], ['email' => $data['email']], $data['reason']);
        $at = now()->format('Y-m-d H:i');
        foreach ([[$data['email'], true], [$old, false]] as [$to, $toNew]) {
            try {
                Mail::to($to, $user->name)->send(new LoginEmailChangedMail($user, $old, $data['email'], $toNew, $at));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return back()->with('status', "{$user->name} さんのログイン用メールアドレスを {$data['email']} に変更し、新旧両方のアドレスにお知らせしました。");
    }

    private function setStatus(Request $request, Merchant $merchant, string $status): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        if ($merchant->status === $status) {
            return back();
        }
        $before = $merchant->status;
        // An operator's decision replaces the nonpayment rule's (Billing\Nonpayment): it is not lifted automatically.
        $merchant->update(['status' => $status, 'suspend_reason' => $status === 'suspended' ? $data['reason'] : null,
            'nonpayment_suspended_at' => null] + ($status === 'active' ? ['terminated_at' => null] : []));
        AuditLog::record($status === 'suspended' ? 'merchant.suspended' : 'merchant.resumed', $request->user('admin'), $merchant,
            ['status' => $before], ['status' => $status], $data['reason']);
        try {
            Mail::to($merchant->email)->send(new MerchantStatusMail($merchant, $status === 'suspended', $data['reason']));
        } catch (Throwable $e) {
            report($e);
        }

        return back()->with('status', $status === 'suspended'
            ? '利用を停止しました。ログイン・決済・端末はすぐに使えなくなります。'
            : '利用を再開しました。');
    }

    private function rules(bool $creating): array
    {
        return [
            'business_type' => ['required', Rule::in(array_keys(Merchant::BUSINESS_TYPES))],
            'company' => ['required', 'string', 'max:255'],
            'store_name' => ['required', 'string', 'max:255'],
            'industry' => ['required', Rule::in(array_keys(Merchant::INDUSTRIES))],
            'usage' => ['required', Rule::in(array_keys(Merchant::USAGES))],
            'representative' => ['required', 'string', 'max:100'],
            'email' => $creating
                ? ['required', 'email', 'max:255', function ($a, $v, $fail) {
                    if (MerchantUser::where('email', mb_strtolower(trim($v)))->exists()) {
                        $fail('このメールアドレスは、すでに加盟店のログインに使われています。');
                    } elseif (MerchantApplication::where('email', mb_strtolower(trim($v)))->whereIn('status', MerchantApplication::OPEN)->exists()) {
                        $fail('このメールアドレスの申込が審査中です。「審査・変更申請」から確認してください。');
                    }
                }]
                : ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^[0-9+\-() ]{8,}$/'],
            'postal_code' => ['nullable', 'string', 'regex:/^\d{3}-?\d{4}$/'],
            'address' => ['required', 'string', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'agent_code' => ['nullable', 'string', Rule::exists('agents', 'code')],
            'payment_mode' => ['required', Rule::in(array_keys(Merchant::PAYMENT_MODES))],
            'fee_payer' => ['required', Rule::in(array_keys(Merchant::FEE_PAYERS))],
            'enabled_currencies' => ['required', 'array', 'min:1'],
            'enabled_currencies.*' => [Rule::in($this->allCurrencies())],
            'allowed_currencies' => ['nullable', 'array'],
            'allowed_currencies.*' => [Rule::in($this->restricted()->pluck('code')->all())],
            ...BankAccount::rules(),
            ...($creating ? ['consent' => ['accepted']] : []),
        ];
    }

    private function attributes(array $data, ?Merchant $merchant = null): array
    {
        $out = collect($data)->only(['business_type', 'company', 'store_name', 'industry', 'usage', 'representative', 'phone', 'address', 'website', 'payment_mode', 'fee_payer'])->all();
        $out['email'] = mb_strtolower(trim($data['email']));
        $out['postal_code'] = isset($data['postal_code']) ? preg_replace('/^(\d{3})-?(\d{4})$/', '$1-$2', $data['postal_code']) : null;
        $out['agent_id'] = ! empty($data['agent_code']) ? Agent::where('code', strtoupper($data['agent_code']))->value('id') : null;
        // Restricted currencies (USDT): allowing one also turns it on; while it stays allowed, the
        // merchant's own choice in its settings is kept; taking the permission away turns it off.
        $allowed = array_values(array_intersect($this->restricted()->pluck('code')->all(), (array) ($data['allowed_currencies'] ?? [])));
        $keep = array_filter($allowed, fn ($c) => ! $merchant || ! in_array($c, (array) $merchant->allowed_currencies, true)
            || in_array($c, (array) $merchant->enabled_currencies, true));
        $out['enabled_currencies'] = array_values(array_intersect(Currency::where('enabled', true)->orderBy('sort')->pluck('code')->all(),
            [...array_intersect($this->allCurrencies(), $data['enabled_currencies']), ...$keep]));
        $out['allowed_currencies'] = $allowed ?: null;
        $out['bank_account'] = BankAccount::fromInput($data);

        return $out;
    }

    /** Currencies every merchant may use (the admin form's 利用する通貨). */
    private function currencies()
    {
        return Currency::where('enabled', true)->where('restricted', false)->orderBy('sort')->get();
    }

    /** Currencies allowed merchant by merchant (USDT, for merchants outside Japan). */
    private function restricted()
    {
        return Currency::where('enabled', true)->where('restricted', true)->orderBy('sort')->get();
    }

    private function allCurrencies(): array
    {
        return $this->currencies()->pluck('code')->all();
    }
}
