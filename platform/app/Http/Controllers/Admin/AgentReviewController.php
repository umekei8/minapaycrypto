<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AgentApplicationMail;
use App\Models\AdminUser;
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
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** 代理店審査 (mockup a-agent-review): one-step approval that creates the agent and its owner account. */
class AgentReviewController extends Controller
{
    public function index(Request $request): View
    {
        $status = array_key_exists((string) $request->query('status'), AgentApplication::STATUS) ? $request->query('status') : null;

        return view('admin.agent-reviews.index', ['portal' => Portal::Admin, 'status' => $status,
            'counts' => AgentApplication::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'apps' => AgentApplication::with('rank', 'referrer')->when($status, fn ($q, $s) => $q->where('status', $s))
                ->orderByRaw("case when status = 'review' then 0 else 1 end")->orderByDesc('id')->simplePaginate(50)->withQueryString()]);
    }

    public function show(Request $request, AgentApplication $application): View
    {
        return view('admin.agent-reviews.show', ['portal' => Portal::Admin, 'a' => $application->load('rank', 'referrer', 'agent', 'termsVersion'),
            'ranks' => AgentRank::orderBy('sort')->get(), 'admins' => AdminUser::pluck('name', 'id'),
            'logs' => AuditLog::where('subject_type', 'AgentApplication')->where('subject_id', $application->id)->orderBy('id')->get(),
            'emailTaken' => AgentUser::where('email', $application->email)->exists(),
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
        abort_unless($application->status === 'review', 409);
        $data = $request->validate(['agent_rank_id' => ['required', Rule::exists('agent_ranks', 'id')], 'review_memo' => ['nullable', 'string', 'max:2000']],
            [], ['agent_rank_id' => 'ランク', 'review_memo' => '審査メモ']);
        if (AgentUser::where('email', $application->email)->exists()) {
            return back()->withErrors(['approve' => 'このメールアドレスは別の代理店のユーザーで使われています。申込者に別のアドレスを確認してください。']);
        }
        $result = DB::transaction(function () use ($application, $data, $onboarding, $request) {
            $application = AgentApplication::lockForUpdate()->findOrFail($application->id);
            abort_unless($application->status === 'review', 409);
            [$agent, , $sent] = $onboarding->create($application->only(['business_type', 'company', 'representative', 'email', 'phone', 'postal_code', 'address'])
                + ['agent_rank_id' => $data['agent_rank_id'], 'referrer_agent_id' => $application->referrer_agent_id]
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
                $agent->status === 'awaiting_fee' => '加盟金の請求書を送りました。入金を確認すると利用可能になり、パスワード設定のメールを送ります。',
                $sent => 'パスワード設定のメールを送りました。',
                default => '案内メールを送れませんでした。代理店詳細から再送してください。',
            });
    }

    public function reject(Request $request, AgentApplication $application): RedirectResponse
    {
        abort_unless($application->status === 'review', 409);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '却下の理由（社内用）']);
        $application->update(['status' => 'rejected', 'decided_by' => $request->user('admin')->id, 'decided_at' => now()]);
        AuditLog::record('agent_application.rejected', $request->user('admin'), $application, null, null, $data['reason']);
        try {
            Mail::to($application->email)->send(new AgentApplicationMail($application, 'rejected'));
        } catch (Throwable $e) {
            report($e);
        }

        return back()->with('status', '申込を却下し、申込者にお知らせのメールを送りました。');
    }
}
