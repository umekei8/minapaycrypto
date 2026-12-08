<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Mail\AgentApplicationMail;
use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\AgentRank;
use App\Models\AuditLog;
use App\Models\TermsVersion;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/** Public agent application form (mockup c-apply-agent). Closed until agent terms are registered. */
class AgentApplicationController extends Controller
{
    private const LABELS = [
        'referrer_code' => '紹介者コード', 'agent_rank_id' => '希望ランク', 'business_type' => '法人／個人', 'company' => '会社名・屋号',
        'representative' => '代表者名', 'email' => 'メールアドレス', 'phone' => '電話番号', 'postal_code' => '郵便番号', 'address' => '住所',
        'identity' => '本人確認書類', 'registration' => '登記事項証明書', 'consent' => '規約への同意',
    ];

    public function create(Request $request): View
    {
        return view('public.apply-agent', [
            'portal' => Portal::Agent, 'terms' => TermsVersion::current('agent'), 'ranks' => AgentRank::orderBy('sort')->get(),
            'ref' => preg_match('/^[A-Za-z]-?\d{1,6}$/', (string) $request->query('ref')) ? strtoupper((string) $request->query('ref')) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $terms = TermsVersion::current('agent');
        abort_unless($terms, 404);
        if ($request->filled('website_confirm')) {      // honeypot
            return redirect()->route('agent.apply.done');
        }
        $data = $request->validate([
            'referrer_code' => ['nullable', 'string', 'max:16'],
            'agent_rank_id' => ['required', Rule::exists('agent_ranks', 'id')],
            'business_type' => ['required', Rule::in(array_keys(Agent::BUSINESS_TYPES))],
            'company' => ['required', 'string', 'max:100'],
            'representative' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'regex:/^[0-9+\-() ]{10,20}$/'],
            'postal_code' => ['nullable', 'regex:/^\d{3}-?\d{4}$/'],
            'address' => ['required', 'string', 'max:200'],
            'identity' => ['required', ...MerchantApplicationController::FILE_RULE],
            'registration' => ['nullable', 'required_if:business_type,corp', ...MerchantApplicationController::FILE_RULE],
            'consent' => ['accepted'],
            'terms_version' => ['required', Rule::in([(string) $terms->id])],
        ], ['terms_version.in' => '規約が更新されました。最新の規約を確認して、もう一度お申し込みください。', 'registration.required_if' => '法人の場合は登記事項証明書を添付してください。',
            'phone.regex' => '電話番号は数字とハイフンで入力してください。', 'postal_code.regex' => '郵便番号は 123-4567 の形式で入力してください。'], self::LABELS);

        $referrer = null;
        if (! empty($data['referrer_code'])) {
            $referrer = Agent::where('code', strtoupper($data['referrer_code']))->where('status', 'active')->value('id');
            if (! $referrer) {
                return back()->withInput()->withErrors(['referrer_code' => '紹介者コードが見つかりません。紹介元にご確認いただくか、空欄のままお申し込みください。']);
            }
        }
        $stored = [];
        try {
            $app = DB::transaction(function () use ($data, $terms, $referrer, $request, &$stored) {
                $publicId = AgentApplication::nextId();
                $docs = [];
                foreach (array_keys(AgentApplication::DOCUMENTS) as $kind) {
                    if ($file = $request->file($kind)) {
                        $stored[] = $path = $file->store("agent-applications/{$publicId}", 'local');
                        $docs[] = ['kind' => $kind, 'path' => $path, 'name' => mb_substr($file->getClientOriginalName(), 0, 200),
                            'mime' => $file->getMimeType() ?? 'application/octet-stream', 'size' => $file->getSize()];
                    }
                }
                $app = AgentApplication::create(collect($data)->only(['agent_rank_id', 'business_type', 'company', 'representative', 'phone', 'address'])->all() + [
                    'public_id' => $publicId, 'referrer_agent_id' => $referrer, 'email' => mb_strtolower(trim($data['email'])),
                    'postal_code' => isset($data['postal_code']) ? preg_replace('/^(\d{3})-?(\d{4})$/', '$1-$2', $data['postal_code']) : null,
                    'documents' => $docs, 'terms_version_id' => $terms->id, 'terms_agreed_at' => now(), 'ip' => $request->ip(), 'submitted_at' => now(),
                ]);
                AuditLog::record('agent_application.submitted', null, $app, null, ['terms_version' => $terms->version]);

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

        return redirect()->route('agent.apply.done')->with('application', $app->public_id);
    }

    public function done(): View
    {
        return view('public.apply-done', ['portal' => Portal::Agent, 'id' => session('application')]);
    }
}
