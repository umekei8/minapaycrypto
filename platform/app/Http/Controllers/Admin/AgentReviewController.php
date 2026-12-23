<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AgentApplicationMail;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AgentApplication;
use App\Models\AgentRank;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Services\Agents\Onboarding;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * 代理店審査 (mockup a-agent-review). Agent registration includes the merchant review, so it has the same
 * three steps: 1. documents (accepted / returned for re-submission), 2. screening (反社 / business),
 * 3. contract: the agent and its owner account are created. Web applications and admin proxy entries alike.
 */
class AgentReviewController extends Controller
{
    public function index(Request $request): View
    {
        $status = array_key_exists((string) $request->query('status'), AgentApplication::STATUS) ? $request->query('status') : null;

        return view('admin.agent-reviews.index', ['portal' => Portal::Admin, 'status' => $status,
            'counts' => AgentApplication::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'newToday' => AgentApplication::where('submitted_at', '>=', today())->count(),
            'newMonth' => AgentApplication::where('submitted_at', '>=', today()->startOfMonth())->count(),
            'newLastMonth' => AgentApplication::whereBetween('submitted_at', [today()->subMonthNoOverflow()->startOfMonth(), today()->startOfMonth()])->count(),
            'apps' => AgentApplication::with('rank', 'referrer')->when($status, fn ($q, $s) => $q->where('status', $s))
                ->orderByRaw('case when status in ('.implode(',', array_fill(0, count(AgentApplication::OPEN), '?')).') then 0 else 1 end', AgentApplication::OPEN)->orderByDesc('id')->simplePaginate(50)->withQueryString()]);
    }

    public function show(Request $request, AgentApplication $application): View
    {
        return view('admin.agent-reviews.show', ['portal' => Portal::Admin, 'a' => $application->load('rank', 'referrer', 'agent', 'termsVersion'),
            'ranks' => AgentRank::open()->orderBy('sort')->get(), 'admins' => AdminUser::pluck('name', 'id'),
            'logs' => AuditLog::where('subject_type', 'AgentApplication')->where('subject_id', $application->id)->orderBy('id')->get(),
            'emailTaken' => AgentUser::where('email', $application->email)->exists(),
            'canAssign' => $application->isOpen() && $application->assignee_id !== $request->user('admin')->id,
            'canAct' => $request->user('admin')->hasRole('super', 'admin', 'reviewer')]);
    }

    public function document(AgentApplication $application, string $kind): StreamedResponse
    {
        $doc = collect($application->documents)->firstWhere('kind', $kind);
        abort_unless($doc && Storage::disk('local')->exists($doc['path']), 404);
        AuditLog::record('agent_application.document_viewed', request()->user('admin'), $application, null, ['document' => $kind]);
        $inline = $doc['mime'] === 'application/pdf' || str_starts_with($doc['mime'], 'image/');

        return Storage::disk('local')->response($doc['path'], $doc['name'],
            ['Content-Type' => $doc['mime'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'], $inline ? 'inline' : 'attachment');
    }

    public function approve(Request $request, AgentApplication $application, Onboarding $onboarding): RedirectResponse
    {
        abort_unless($application->status === 'contract', 409);
        $data = $request->validate(['agent_rank_id' => ['required', Rule::exists('agent_ranks', 'id'), AgentRank::openRule()], 'review_memo' => ['nullable', 'string', 'max:2000']],
            [], ['agent_rank_id' => 'ランク', 'review_memo' => '審査メモ']);
        if (AgentUser::where('email', $application->email)->exists()) {
            return back()->withErrors(['approve' => 'このメールアドレスは別の代理店のユーザーで使われています。申込者に別のアドレスを確認してください。']);
        }
        if ($application->merchant_id && Agent::where('merchant_id', $application->merchant_id)->exists()) {
            return back()->withErrors(['approve' => 'この加盟店はすでに代理店として登録されています。']);
        }
        $result = DB::transaction(function () use ($application, $data, $onboarding, $request) {
            $application = AgentApplication::lockForUpdate()->findOrFail($application->id);
            abort_unless($application->status === 'contract', 409);
            [$agent, , $sent] = $onboarding->create($application->only(['business_type', 'company', 'representative', 'email', 'phone', 'postal_code', 'address'])
                + ['agent_rank_id' => $data['agent_rank_id'], 'referrer_agent_id' => $application->referrer_agent_id, 'merchant_id' => $application->merchant_id]
                // Proxy entries carry what only the admin form asks for (registration number, payout account).
                + array_filter((array) $application->proxy_settings, fn ($v) => $v !== null), $application->representative, $request->user('admin'),
                ['terms_consent' => ['application' => $application->public_id, 'terms_version_id' => $application->terms_version_id, 'agreed_at' => $application->terms_agreed_at->toIso8601String()]
                    + ($application->source === 'proxy' ? ['proxy' => true] : [])]);
            $application->update(['status' => 'approved', 'agent_id' => $agent->id, 'review_memo' => $data['review_memo'] ?? $application->review_memo,
                'decided_by' => $request->user('admin')->id, 'decided_at' => now()]);
            AuditLog::record('agent_application.approved', $request->user('admin'), $application, null, ['agent' => $agent->code, 'rank' => $agent->rank->code]);

            return [$agent, $sent];
        });
        [$agent, $sent] = $result;

        return redirect()->route('admin.agents.show', $agent)->with('status', "{$agent->code} を発行しました。"
            .match (true) {
                $agent->status === 'awaiting_fee' => '加盟金の請求書を送りました。入金を確認すると利用可能になり、'.($agent->merchant_id ? '利用開始' : 'パスワード設定').'のメールを送ります。',
                $sent => $agent->merchant_id ? '加盟店管理画面で代理店機能が使えることをメールで知らせました。' : 'パスワード設定のメールを送りました。',
                default => '案内メールを送れませんでした。代理店詳細から再送してください。',
            });
    }

    public function assign(Request $request, AgentApplication $application): RedirectResponse
    {
        abort_unless($application->isOpen(), 409);
        $application->update(['assignee_id' => $request->user('admin')->id]);
        AuditLog::record('agent_application.assigned', $request->user('admin'), $application);

        return back()->with('status', '担当者になりました。');
    }

    /** Step 1: every document accepted → step 2; any returned → the applicant re-submits through a signed link. */
    public function checkDocuments(Request $request, AgentApplication $application): RedirectResponse
    {
        abort_unless($application->status === 'documents', 409);
        $docs = collect($application->documents);
        $data = $request->validate([
            'doc' => ['required', 'array'], 'doc.*' => ['required', Rule::in(['accepted', 'returned'])],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [], ['reason' => '再提出の理由']);
        if ($docs->contains(fn ($d) => ! isset($data['doc'][$d['kind']]))) {
            return back()->withErrors(['doc' => 'すべての書類について、確認済か再提出依頼かを選んでください。']);
        }
        $returned = $docs->filter(fn ($d) => $data['doc'][$d['kind']] === 'returned')->pluck('kind')->values()->all();
        if ($returned !== [] && blank($data['reason'] ?? null)) {
            return back()->withInput()->withErrors(['reason' => '再提出をお願いする理由を入力してください（申込者へのメールに載ります）。']);
        }
        DB::transaction(function () use ($application, $docs, $data, $returned, $request) {
            $application->update([
                'documents' => $docs->map(fn ($d) => ['status' => $data['doc'][$d['kind']]] + $d)->all(),
                ...($returned === [] ? ['status' => 'review', 'decision_reason' => null] : ['status' => 'incomplete', 'decision_reason' => $data['reason']]),
            ]);
            AuditLog::record($returned === [] ? 'agent_application.documents_ok' : 'agent_application.documents_returned', $request->user('admin'),
                $application, null, ['returned' => $returned], $returned === [] ? null : $data['reason']);
        });
        if ($returned !== []) {
            $this->mail($application, 'documents', URL::temporarySignedRoute('agent.apply.documents', now()->addDays(14), ['application' => $application]));

            return back()->with('status', '申込者に書類の再提出をお願いするメールを送りました。');
        }

        return back()->with('status', '書類確認を完了し、ステップ2（審査）へ進めました。');
    }

    /** Step 2: anti-social-forces screening and the business check; both fine → step 3. */
    public function screen(Request $request, AgentApplication $application): RedirectResponse
    {
        abort_unless($application->status === 'review', 409);
        $data = $request->validate([
            'screening' => ['required', Rule::in(array_keys(AgentApplication::SCREENING))],
            'industry_check' => ['required', Rule::in(array_keys(AgentApplication::INDUSTRY_CHECK))],
            'review_memo' => ['nullable', 'string', 'max:2000'],
        ], [], ['screening' => '反社チェック結果', 'industry_check' => '事業内容の判定', 'review_memo' => '審査メモ']);
        $pass = $data['screening'] === 'ok' && $data['industry_check'] === 'ok';
        $application->update($data + ($pass ? ['status' => 'contract'] : []));
        AuditLog::record($pass ? 'agent_application.screened' : 'agent_application.screening_saved', $request->user('admin'), $application, null,
            ['screening' => $data['screening'], 'industry_check' => $data['industry_check']]);

        return back()->with('status', $pass ? '審査を完了し、ステップ3（契約・アカウント発行）へ進めました。'
            : '審査結果を保存しました。「問題なし」「取扱可」でないため、ステップ3へは進めません（必要なら却下してください）。');
    }

    public function reject(Request $request, AgentApplication $application): RedirectResponse
    {
        abort_unless($application->isOpen(), 409);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '却下の理由（社内用）']);
        $application->update(['status' => 'rejected', 'decided_by' => $request->user('admin')->id, 'decided_at' => now()]);
        AuditLog::record('agent_application.rejected', $request->user('admin'), $application, null, null, $data['reason']);
        $this->mail($application, 'rejected');

        return back()->with('status', '申込を却下し、申込者にお知らせのメールを送りました。');
    }

    private function mail(AgentApplication $application, string $kind, ?string $url = null): void
    {
        try {
            Mail::to($application->email)->send(new AgentApplicationMail($application, $kind, $url));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
