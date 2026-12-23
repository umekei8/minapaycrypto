<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Mail\AgentApplicationMail;
use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\AgentRank;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantApplication;
use App\Models\MerchantUser;
use App\Models\TermsVersion;
use App\Support\IdentityDocuments;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Public agent application form (mockup c-apply-agent). An agent is also a merchant: the form asks for the
 * store as well, and creates a merchant application (merchant review) linked to the agent application, which
 * waits in "merchant_review" until that review is decided. Closed until agent and merchant terms are registered.
 * Existing merchants apply from the merchant portal instead (Merchant\AgentApplicationController).
 */
class AgentApplicationController extends Controller
{
    private const LABELS = [
        'referrer_code' => '紹介者コード', 'agent_rank_id' => '希望ランク', 'business_type' => '法人／個人', 'company' => '会社名・屋号',
        'representative' => '代表者名', 'email' => 'メールアドレス', 'phone' => '電話番号', 'postal_code' => '郵便番号', 'address' => '住所',
        'consent' => '規約への同意', 'merchant_review' => '加盟店審査',
        'usage' => 'ご利用方法', 'store_name' => '店舗名', 'industry' => '業種', 'website' => 'ウェブサイト', 'monthly_volume' => '月間の想定決済額', 'terminal_count' => '端末の台数',
    ] + IdentityDocuments::LABELS;

    public function create(Request $request): View
    {
        return view('public.apply-agent', [
            'portal' => Portal::Agent, 'terms' => TermsVersion::current('agent'), 'merchantTerms' => TermsVersion::current('merchant'), 'ranks' => AgentRank::open()->orderBy('sort')->get(),
            'ref' => preg_match('/^[A-Za-z]-?\d{1,6}$/', (string) $request->query('ref')) ? strtoupper((string) $request->query('ref')) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $terms = TermsVersion::current('agent');
        $merchantTerms = TermsVersion::current('merchant');
        abort_unless($terms && $merchantTerms, 404);
        if ($request->filled('website_confirm')) {      // honeypot
            return redirect()->route('agent.apply.done');
        }
        // A double tap (or a resend after a slow upload) of the same form returns the application already received.
        $submission = preg_match('/^[A-Za-z0-9-]{16,40}$/', (string) $request->input('submission_id')) ? (string) $request->input('submission_id') : null;
        if ($submission && ($done = AgentApplication::where('submission_id', $submission)->value('public_id'))) {
            return redirect()->route('agent.apply.done')->with('application', $done);
        }
        $data = $request->validate([
            'referrer_code' => ['nullable', 'string', 'max:16'],
            'agent_rank_id' => ['required', Rule::exists('agent_ranks', 'id'), AgentRank::openRule()],
            'business_type' => ['required', Rule::in(array_keys(Agent::BUSINESS_TYPES))],
            'company' => ['required', 'string', 'max:100'],
            'representative' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'regex:/^[0-9+\-() ]{10,20}$/'],
            'postal_code' => ['nullable', 'regex:/^\d{3}-?\d{4}$/'],
            'address' => ['required', 'string', 'max:200'],
            'usage' => ['required', Rule::in(['both', 'online'])],
            'store_name' => ['required', 'string', 'max:100'],
            'industry' => ['required', Rule::in(array_keys(Merchant::INDUSTRIES))],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'monthly_volume' => ['nullable', Rule::in(array_keys(MerchantApplication::VOLUMES))],
            'terminal_count' => ['nullable', 'required_if:usage,both', 'integer', 'min:1', 'max:50'],
            ...IdentityDocuments::rules(),
            'consent' => ['accepted'],
            'consent_read' => ['accepted'],
            'merchant_terms' => ['accepted'],
            'merchant_terms_read' => ['accepted'],
            'merchant_review' => ['accepted'],
            'terms_version' => ['required', Rule::in([(string) $terms->id])],
            'merchant_terms_version' => ['required', Rule::in([(string) $merchantTerms->id])],
        ], ['consent.accepted' => '代理店規約に同意してください。', 'merchant_review.accepted' => '加盟店審査をあわせて受けることに同意してください。', 'terms_version.in' => '規約が更新されました。最新の規約を確認して、もう一度お申し込みください。', 'consent_read.accepted' => '規約を最後までお読みください（規約の枠を一番下までスクロールするか、全文を開いてください）。', 'merchant_terms_read.accepted' => '加盟店規約を最後までお読みください。', 'merchant_terms.accepted' => '加盟店規約への同意が必要です。',
            'merchant_terms_version.in' => '規約が更新されました。最新の規約を確認して、もう一度お申し込みください。',
            'phone.regex' => '電話番号は数字とハイフンで入力してください。', 'postal_code.regex' => '郵便番号は 123-4567 の形式で入力してください。'], self::LABELS);

        if (MerchantUser::where('email', mb_strtolower(trim($data['email'])))->exists()) {
            return back()->withInput()->withErrors(['email' => 'このメールアドレスは加盟店として登録済みです。加盟店管理画面にログインし、メニューの「代理店に申し込む」からお申し込みください。']);
        }
        $referrer = null;
        if (! empty($data['referrer_code'])) {
            $referrer = Agent::where('code', strtoupper($data['referrer_code']))->where('status', 'active')->value('id');
            if (! $referrer) {
                return back()->withInput()->withErrors(['referrer_code' => '紹介者コードが見つかりません。コードをご確認ください。紹介者に正しいコードをお問い合わせください。']);
            }
        }
        $stored = [];
        try {
            $app = DB::transaction(function () use ($data, $terms, $merchantTerms, $referrer, $request, $submission, &$stored) {
                $email = mb_strtolower(trim($data['email']));
                $postal = isset($data['postal_code']) ? preg_replace('/^(\d{3})-?(\d{4})$/', '$1-$2', $data['postal_code']) : null;
                // The merchant review: documents are kept (and checked) on the merchant application.
                $merchantApp = MerchantApplication::create(collect($data)->only(['usage', 'business_type', 'company', 'store_name', 'industry',
                    'representative', 'phone', 'address', 'website', 'monthly_volume'])->all() + [
                        'public_id' => MerchantApplication::nextId(), 'source' => 'agent', 'agent_id' => $referrer, 'email' => $email, 'postal_code' => $postal,
                        'terminal_count' => $data['usage'] === 'both' ? (int) $data['terminal_count'] : null,
                        'terms_version_id' => $merchantTerms->id, 'terms_agreed_at' => now(), 'ip' => $request->ip(), 'submitted_at' => now(),
                    ]);
                foreach (array_keys(IdentityDocuments::KINDS) as $kind) {
                    if ($file = $request->file($kind)) {
                        $stored[] = MerchantApplicationController::storeDocument($merchantApp, $kind, $file, $kind === 'registration' ? null : $data['id_type']);
                    }
                }
                AuditLog::record('application.submitted', null, $merchantApp, null, ['terms_version' => $merchantTerms->version, 'via' => 'agent_application']);
                $app = AgentApplication::create(collect($data)->only(['agent_rank_id', 'business_type', 'company', 'representative', 'phone', 'address'])->all() + [
                    'public_id' => AgentApplication::nextId(), 'submission_id' => $submission, 'referrer_agent_id' => $referrer, 'email' => $email, 'postal_code' => $postal,
                    'merchant_application_id' => $merchantApp->id, 'status' => AgentApplication::MERCHANT_REVIEW, 'documents' => [],
                    'terms_version_id' => $terms->id, 'terms_agreed_at' => now(), 'merchant_review_agreed_at' => now(), 'ip' => $request->ip(), 'submitted_at' => now(),
                ]);
                AuditLog::record('agent_application.submitted', null, $app, null, ['terms_version' => $terms->version, 'merchant_application' => $merchantApp->public_id]);

                return $app;
            });
        } catch (Throwable $e) {
            foreach ($stored as $path) {
                Storage::disk('local')->delete($path);
            }
            if ($submission && ($done = AgentApplication::where('submission_id', $submission)->value('public_id'))) {
                return redirect()->route('agent.apply.done')->with('application', $done);   // the twin request won the race
            }
            throw $e;
        }
        try {
            Mail::to($app->email)->send(new AgentApplicationMail($app, 'received'));
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('agent.apply.done')->with('application', $app->public_id);
    }

    public function done(): View
    {
        return view('public.apply-done', ['portal' => Portal::Agent, 'id' => session('application')]);
    }

    /** Signed link from the "please re-submit" mail: the documents marked returned can be replaced. */
    public function documents(AgentApplication $application): View
    {
        abort_unless($application->status === 'incomplete', 410);

        return view('public.apply-agent-documents', ['portal' => Portal::Agent, 'app' => $application,
            'returned' => collect($application->documents)->where('status', 'returned')->values()]);
    }

    public function resubmit(Request $request, AgentApplication $application): RedirectResponse
    {
        abort_unless($application->status === 'incomplete', 410);
        $docs = collect($application->documents);
        $returned = $docs->where('status', 'returned');
        $request->validate($returned->mapWithKeys(fn ($d) => ['doc_'.$d['kind'] => ['required', ...IdentityDocuments::FILE_RULE]])->all(), [],
            $returned->mapWithKeys(fn ($d) => ['doc_'.$d['kind'] => IdentityDocuments::label($d['kind'], $d['id_type'] ?? null)])->all());
        $old = [];
        $docs = $docs->map(function ($d) use ($request, $application, &$old) {
            if (($d['status'] ?? null) !== 'returned') {
                return $d;
            }
            $file = $request->file('doc_'.$d['kind']);
            $old[] = $d['path'];

            return ['path' => $file->store("agent-applications/{$application->public_id}", 'local'), 'name' => mb_substr($file->getClientOriginalName(), 0, 200),
                'mime' => $file->getMimeType() ?? 'application/octet-stream', 'size' => $file->getSize(), 'status' => 'pending'] + $d;
        });
        DB::transaction(function () use ($application, $docs, $returned) {
            $application->update(['documents' => $docs->values()->all(), 'status' => 'documents']);
            AuditLog::record('agent_application.resubmitted', null, $application, null, ['documents' => $returned->pluck('kind')->values()->all()]);
        });
        Storage::disk('local')->delete($old);

        return redirect()->route('agent.apply.done')->with('application', $application->public_id)->with('resubmitted', true);
    }
}
