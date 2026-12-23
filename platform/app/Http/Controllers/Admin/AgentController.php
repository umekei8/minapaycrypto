<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\MerchantApplicationController;
use App\Mail\AgentApplicationMail;
use App\Mail\AgentStatusMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\AgentChangeRequest;
use App\Models\AgentJoinFee;
use App\Models\AgentRank;
use App\Models\AgentSettlement;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\MerchantUser;
use App\Models\Payment;
use App\Models\RegistrationDocument;
use App\Models\TerminalShipment;
use App\Models\TermsVersion;
use App\Services\Agents\JoinFees;
use App\Services\Agents\Onboarding;
use App\Services\Agents\Welcome;
use App\Services\Auth\Invitations;
use App\Support\Csv;
use App\Support\IdentityDocuments;
use App\Support\Zengin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
/**
 * 代理店管理 and 代理店の代理登録 (applications from the web form are approved in 代理店審査).
 * The owner gets the password-setup e-mail.
 */
use Throwable;

class AgentController extends Controller
{
    private const LABELS = [
        'agent_rank_id' => 'ランク', 'referrer_code' => '紹介元の代理店コード', 'business_type' => '法人／個人', 'company' => '会社名・屋号',
        'representative' => '代表者名', 'email' => 'メールアドレス', 'phone' => '電話番号', 'postal_code' => '郵便番号', 'address' => '住所', 'invoice_registration_number' => 'インボイス登録番号',
        'bank_name' => '金融機関名', 'bank_code' => '金融機関コード', 'bank_branch' => '支店名', 'branch_code' => '支店コード', 'bank_type' => '口座種別', 'bank_number' => '口座番号', 'bank_holder' => '口座名義（カナ）',
        'consent' => '規約への同意', 'merchant_review' => '加盟店審査',
    ];

    public function __construct(private Invitations $invitations) {}

    public function index(Request $request): View
    {
        [$status, $rank] = $this->listFilters($request);
        $agents = $this->listQuery($status, $rank)->with('rank')->withCount('merchants')->orderBy('code')->simplePaginate(50)->withQueryString();

        return view('admin.agents.index', [
            'agents' => $agents, 'status' => $status, 'rank' => $rank, 'ranks' => AgentRank::orderBy('sort')->get(),
            'counts' => $this->listQuery(null, $rank)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'joinedMonth' => Agent::where('created_at', '>=', today()->startOfMonth())->count(),
            'canEdit' => $request->user('admin')->hasRole('super', 'admin'),
        ]);
    }

    /** The list as CSV (no bank account). */
    public function csv(Request $request): StreamedResponse
    {
        [$status, $rank] = $this->listFilters($request);
        AuditLog::record('agents.exported', $request->user('admin'), null, null, array_filter(['status' => $status, 'rank' => $rank]));
        $q = $this->listQuery($status, $rank)->with(['rank', 'referrer:id,code'])->withCount('merchants');

        return Csv::download('agents', ['代理店コード', '代理店名', '法人／個人', '代表者', 'ランク', '紹介元代理店', '紹介加盟店数', 'メール', '電話番号',
            '郵便番号', '住所', '適格請求書の登録番号', '状態', '停止理由', '登録日'], function ($write) use ($q) {
                $q->orderBy('code')->chunkById(500, function ($rows) use ($write) {
                    foreach ($rows as $a) {
                        $write([$a->code, $a->company, Agent::BUSINESS_TYPES[$a->business_type] ?? $a->business_type, $a->representative,
                            trim(($a->rank?->code ?? '').' '.($a->rank?->name ?? '')), $a->referrer?->code, $a->merchants_count, $a->email, $a->phone,
                            $a->postal_code, $a->address, $a->invoice_registration_number, Agent::STATUS[$a->status][0] ?? $a->status, $a->suspend_reason,
                            $a->created_at->format('Y-m-d')]);
                    }
                });
            });
    }

    private function listFilters(Request $request): array
    {
        return [array_key_exists((string) $request->query('status'), Agent::STATUS) ? $request->query('status') : null, $request->integer('rank') ?: null];
    }

    private function listQuery(?string $status, ?int $rank)
    {
        return Agent::query()->when($status, fn ($q) => $q->where('status', $status))->when($rank, fn ($q) => $q->where('agent_rank_id', $rank));
    }

    public function create(): View
    {
        return view('admin.agents.form', ['a' => new Agent(['agent_rank_id' => AgentRank::open()->orderBy('sort')->value('id')]), 'ranks' => AgentRank::open()->orderBy('sort')->get()]);
    }

    public function store(Request $request, Onboarding $onboarding): RedirectResponse
    {
        $this->normalize($request);
        $data = $request->validate($this->rules(true) + IdentityDocuments::rules() + [
            // The store for the merchant review that goes with the agent registration.
            'usage' => ['required', Rule::in(['both', 'online'])],
            'store_name' => ['required', 'string', 'max:100'],
            'industry' => ['required', Rule::in(array_keys(Merchant::INDUSTRIES))],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'monthly_volume' => ['nullable', Rule::in(array_keys(MerchantApplication::VOLUMES))],
            'terminal_count' => ['nullable', 'required_if:usage,both', 'integer', 'min:1', 'max:50'],
        ], [], self::LABELS + IdentityDocuments::LABELS + ['usage' => 'ご利用方法', 'store_name' => '店舗名', 'industry' => '業種', 'website' => 'ウェブサイト',
            'monthly_volume' => '月間の想定決済額', 'terminal_count' => '端末の台数']);
        $terms = TermsVersion::current('agent');
        $merchantTerms = TermsVersion::current('merchant');
        if (! $terms || ! $merchantTerms) {
            return back()->withInput()->withErrors(['consent' => '代理店規約・加盟店規約が登録されていないため、代理入力できません。先に「規約の管理」で登録してください。']);
        }
        if (MerchantUser::where('email', mb_strtolower(trim($data['email'])))->exists()) {
            return back()->withInput()->withErrors(['email' => 'このメールアドレスは加盟店として登録済みです。既存の加盟店は、加盟店管理画面の「代理店に申し込む」から申し込みます。']);
        }
        $admin = $request->user('admin');
        $attrs = $this->attributes($data);
        $stored = [];
        try {
            $app = DB::transaction(function () use ($attrs, $data, $terms, $merchantTerms, $admin, $request, &$stored) {
                $merchantApp = MerchantApplication::create(collect($attrs)->only(['business_type', 'company', 'representative', 'email', 'phone', 'postal_code', 'address'])->all()
                    + collect($data)->only(['usage', 'store_name', 'industry', 'website', 'monthly_volume'])->all() + [
                        'public_id' => MerchantApplication::nextId(), 'source' => 'agent', 'created_by' => $admin->id, 'agent_id' => $attrs['referrer_agent_id'],
                        'terminal_count' => $data['usage'] === 'both' ? (int) $data['terminal_count'] : null, 'status' => 'documents',
                        'terms_version_id' => $merchantTerms->id, 'terms_agreed_at' => now(), 'ip' => $request->ip(), 'submitted_at' => now(),
                    ]);
                foreach (array_keys(IdentityDocuments::KINDS) as $kind) {
                    if ($file = $request->file($kind)) {
                        $stored[] = MerchantApplicationController::storeDocument($merchantApp, $kind, $file, $kind === 'registration' ? null : $data['id_type']);
                    }
                }
                AuditLog::record('application.proxy_submitted', $admin, $merchantApp, null, ['terms_version' => $merchantTerms->version, 'via' => 'agent_application']);
                $app = AgentApplication::create(collect($attrs)->only(['agent_rank_id', 'business_type', 'company', 'representative', 'email', 'phone', 'postal_code', 'address'])->all() + [
                    'public_id' => AgentApplication::nextId(), 'source' => 'proxy', 'created_by' => $admin->id, 'referrer_agent_id' => $attrs['referrer_agent_id'],
                    'proxy_settings' => collect($attrs)->only(['invoice_registration_number', 'bank_account'])->all(),
                    'merchant_application_id' => $merchantApp->id, 'status' => AgentApplication::MERCHANT_REVIEW, 'documents' => [], 'terms_version_id' => $terms->id, 'terms_agreed_at' => now(), 'merchant_review_agreed_at' => now(), 'ip' => $request->ip(), 'submitted_at' => now(),
                ]);
                AuditLog::record('agent_application.proxy_submitted', $admin, $app, null, ['terms_version' => $terms->version]);

                return $app;
            });
        } catch (Throwable $e) {
            foreach ($stored as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
        try {
            Mail::to($app->email)->send(new AgentApplicationMail($app, 'received'));
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.agent-reviews.show', $app)->with('status', "申込 {$app->public_id} として受け付け、加盟店審査 {$app->merchantApplication->public_id} もあわせて作成しました。加盟店審査（書類確認・審査）の承認後、ステップ3で代理店コードを発行します。");
    }

    public function show(Request $request, Agent $agent, JoinFees $joinFees): View
    {
        $merchants = $agent->merchants()->orderBy('code')->get();
        $month = Payment::whereIn('merchant_id', $merchants->pluck('id')->all() ?: [0])->whereIn('status', ['confirmed', 'overpaid'])
            ->where('confirmed_at', '>=', now()->startOfMonth())->toBase()
            ->selectRaw('merchant_id, count(*) as n, sum(total_jpy) as yen')->groupBy('merchant_id')->get()->keyBy('merchant_id');

        return view('admin.agents.show', [
            'a' => $agent->load('rank', 'referrer'), 'term' => $agent->rank->termsOn(), 'merchants' => $merchants, 'month' => $month,
            'applications' => MerchantApplication::where('agent_id', $agent->id)->whereIn('status', MerchantApplication::OPEN)->orderByDesc('id')->get(),
            'referred' => Agent::where('referrer_agent_id', $agent->id)->orderBy('code')->get(),
            'users' => $agent->users()->orderBy('id')->get(),
            'orders' => $agent->terminalOrders()->orderByDesc('id')->limit(20)->get(), 'terminalCount' => $agent->terminals()->count(),
            'logs' => AuditLog::where('subject_type', 'Agent')->where('subject_id', $agent->id)->latest('id')->limit(30)->get(),
            'admins' => AdminUser::pluck('name', 'id'),
            'canEdit' => $request->user('admin')->hasRole('super', 'admin'),
            'documents' => RegistrationDocument::where('agent_id', $agent->id)->orderBy('id')->get(),
            'applicationDocs' => AgentApplication::where('agent_id', $agent->id)->get()
                ->flatMap(fn ($app) => collect($app->documents)->map(fn ($d) => ['label' => IdentityDocuments::label($d['kind'], $d['id_type'] ?? null),
                    'name' => $d['name'], 'url' => route('admin.agent-reviews.document', [$app, $d['kind']]), 'source' => $app->public_id])),
            'canViewDocs' => $request->user('admin')->hasRole('super', 'admin', 'reviewer'),
            'joinFees' => AgentJoinFee::where('agent_id', $agent->id)->orderByDesc('id')->get(),
            'canIssueJoinFee' => $request->user('admin')->hasRole('super', 'admin', 'accounting') && ! $joinFees->blockers($agent),
            'shipments' => TerminalShipment::with('merchant:id,code,store_name')->where('agent_id', $agent->id)->orderByDesc('id')->limit(30)->get(),
            'settlements' => AgentSettlement::where('agent_id', $agent->id)->orderByDesc('period')->limit(24)->get(),
            'changes' => AgentChangeRequest::where('agent_id', $agent->id)->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    public function edit(Agent $agent): View
    {
        // An existing agent keeps its rank (L1 included); a change goes to a rank that takes new agents.
        return view('admin.agents.form', ['a' => $agent, 'ranks' => AgentRank::open()->orWhere('id', $agent->agent_rank_id)->orderBy('sort')->get()]);
    }

    public function update(Request $request, Agent $agent): RedirectResponse
    {
        $this->normalize($request);
        $data = $request->validate($this->rules(false, $agent), [], self::LABELS);
        $new = $this->attributes($data);
        $before = $agent->only(array_keys($new));
        $agent->update($new);
        $after = $agent->fresh()->only(array_keys($new));
        $changed = array_keys(array_filter($after, fn ($v, $k) => $v != $before[$k], ARRAY_FILTER_USE_BOTH));
        if ($changed) {
            // The payout account is logged by name only, never its details.
            $values = fn (array $a) => array_intersect_key(array_diff_key($a, ['bank_account' => 1]), array_flip($changed))
                + (in_array('bank_account', $changed, true) ? ['bank_account' => '（変更あり）'] : []);
            AuditLog::record('agent.updated', $request->user('admin'), $agent, $values($before), $values($after));
        }

        return redirect()->route('admin.agents.show', $agent)->with('status', $changed ? '代理店情報を更新しました。' : '変更はありませんでした。');
    }

    public function suspend(Request $request, Agent $agent): RedirectResponse
    {
        return $this->setStatus($request, $agent, 'suspended');
    }

    public function resume(Request $request, Agent $agent): RedirectResponse
    {
        return $this->setStatus($request, $agent, 'active');
    }

    public function resendInvitation(Request $request, Agent $agent, AgentUser $user): RedirectResponse
    {
        abort_unless((int) $user->agent_id === (int) $agent->id, 404);
        abort_if($agent->status === 'awaiting_fee', 409, '加盟金の入金確認後に案内メールを送ります。');
        // An agent that is also a merchant signs in through the merchant portal: it gets the start notice again, not a password link.
        if ($agent->merchant_id) {
            abort_unless(app(Welcome::class)->send($agent, $user), 503, '案内メールを送れませんでした。時間をおいてもう一度お試しください。');
        } else {
            $this->invitations->send($user);
        }
        AuditLog::record('agent.invitation_resent', $request->user('admin'), $agent, null, ['email' => $user->email]);

        return back()->with('status', $user->email.' に'.($agent->merchant_id ? '利用開始のお知らせメール' : 'パスワード設定の案内メール').'を再送しました。');
    }

    private function setStatus(Request $request, Agent $agent, string $status): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        if ($agent->status === $status) {
            return back();
        }
        if ($agent->status === 'awaiting_fee') {
            // Started before the join fee is paid (operator's decision, with the reason logged).
            abort_unless($status === 'active', 409);
            $sent = app(JoinFees::class)->activate($agent, $request->user('admin'), $data['reason']);

            $mail = $agent->merchant_id ? '利用開始のお知らせメール' : 'パスワード設定の案内メール';

            return back()->with('status', '利用を開始しました。'.($sent ? "{$mail}を送りました。" : '案内メールを送れませんでした。ユーザー欄から再送してください。'));
        }
        $agent->update(['status' => $status, 'suspend_reason' => $status === 'suspended' ? $data['reason'] : null]);
        AuditLog::record($status === 'suspended' ? 'agent.suspended' : 'agent.resumed', $request->user('admin'), $agent,
            ['status' => $status === 'suspended' ? 'active' : 'suspended'], ['status' => $status], $data['reason']);
        try {
            Mail::to($agent->email)->send(new AgentStatusMail($agent, $status === 'suspended', $data['reason']));
        } catch (Throwable $e) {
            report($e);
        }

        return back()->with('status', $status === 'suspended' ? '利用を停止しました。代理店管理画面にはログインできなくなります（紹介済みの加盟店の決済は止まりません）。' : '利用を再開しました。');
    }

    private function normalize(Request $request): void
    {
        if ($request->filled('invoice_registration_number')) {
            $request->merge(['invoice_registration_number' => strtoupper(mb_convert_kana(trim((string) $request->input('invoice_registration_number')), 'a'))]);
        }
        if ($request->filled('bank_holder')) {
            // Bank holders are full-width katakana; half-width input is converted first.
            $request->merge(['bank_holder' => mb_convert_kana(trim((string) $request->input('bank_holder')), 'KVas')]);
        }
        $request->merge(['referrer_code' => $request->filled('referrer_code') ? strtoupper(trim((string) $request->input('referrer_code'))) : null]);
    }

    private function rules(bool $creating, ?Agent $agent = null): array
    {
        return [
            'agent_rank_id' => ['required', Rule::exists('agent_ranks', 'id'), AgentRank::openRule($agent?->agent_rank_id)],
            'referrer_code' => ['nullable', 'string', Rule::exists('agents', 'code'), Rule::notIn([$agent?->code])],
            'business_type' => ['required', Rule::in(array_keys(Agent::BUSINESS_TYPES))],
            'company' => ['required', 'string', 'max:255'],
            'representative' => ['required', 'string', 'max:100'],
            'email' => $creating
                ? ['required', 'email', 'max:255', function ($a, $v, $fail) {
                    if (AgentUser::where('email', mb_strtolower(trim($v)))->exists()) {
                        $fail('このメールアドレスは、すでに代理店のログインに使われています。');
                    } elseif (AgentApplication::where('email', mb_strtolower(trim($v)))->whereIn('status', AgentApplication::OPEN)->exists()) {
                        $fail('このメールアドレスの申込が審査中です。「代理店審査」から確認してください。');
                    }
                }]
                : ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^[0-9+\-() ]{8,}$/'],
            'postal_code' => ['nullable', 'string', 'regex:/^\d{3}-?\d{4}$/'],
            'address' => ['required', 'string', 'max:255'],
            'invoice_registration_number' => ['nullable', 'regex:/^T\d{13}$/'],
            // Payout account for rewards: all fields or none.
            'bank_name' => ['nullable', 'required_with:bank_branch,bank_number,bank_holder,bank_code,branch_code', 'string', 'max:50'],
            'bank_code' => ['nullable', 'required_with:bank_name', 'regex:/^\d{4}$/'],
            'bank_branch' => ['nullable', 'required_with:bank_name', 'string', 'max:50'],
            'branch_code' => ['nullable', 'required_with:bank_name', 'regex:/^\d{3}$/'],
            'bank_type' => ['nullable', 'required_with:bank_name', Rule::in(array_keys(Agent::BANK_TYPES))],
            'bank_number' => ['nullable', 'required_with:bank_name', 'regex:/^\d{7}$/'],
            'bank_holder' => ['nullable', 'required_with:bank_name', 'string', 'max:60', function ($a, $v, $fail) {
                if (Zengin::kana($v) === null || mb_strlen((string) Zengin::kana($v)) > 30) {
                    $fail('口座名義は、カナ・英数字と ( ) . - / , で30文字以内（半角換算）で入力してください。');
                }
            }],
        ] + ($creating ? ['consent' => ['accepted'], 'merchant_review' => ['accepted']] : []);
    }

    private function attributes(array $data): array
    {
        $out = collect($data)->only(['agent_rank_id', 'business_type', 'company', 'representative', 'phone', 'address'])->all();
        $out['invoice_registration_number'] = ($data['invoice_registration_number'] ?? null) ?: null;
        $out['email'] = mb_strtolower(trim($data['email']));
        $out['postal_code'] = isset($data['postal_code']) ? preg_replace('/^(\d{3})-?(\d{4})$/', '$1-$2', $data['postal_code']) : null;
        $out['bank_account'] = ! empty($data['bank_name']) ? [
            'bank' => $data['bank_name'], 'bank_code' => $data['bank_code'], 'branch' => $data['bank_branch'], 'branch_code' => $data['branch_code'], 'type' => $data['bank_type'],
            'number' => $data['bank_number'], 'holder' => $data['bank_holder'],
        ] : null;
        $out['referrer_agent_id'] = ! empty($data['referrer_code']) ? Agent::where('code', strtoupper($data['referrer_code']))->value('id') : null;

        return $out;
    }
}
