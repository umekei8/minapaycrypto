<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AgentChangeRequestMail;
use App\Models\AdminUser;
use App\Models\AgentChangeRequest as Change;
use App\Models\AuditLog;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** 代理店の変更申請 (second tab of 代理店審査): approve = apply to the agent and mail it; reject needs a comment. */
class AgentChangeController extends Controller
{
    public function index(Request $request): View
    {
        $status = array_key_exists((string) $request->query('status'), Change::STATUS) ? $request->query('status') : null;

        return view('admin.agent-reviews.changes', [
            'portal' => Portal::Admin, 'status' => $status,
            'counts' => Change::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'changes' => Change::with('agent')->when($status, fn ($q, $s) => $q->where('status', $s))
                ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('id')->simplePaginate(50)->withQueryString(),
            'admins' => AdminUser::pluck('name', 'id'),
        ]);
    }

    public function show(Request $request, Change $change): View
    {
        return view('admin.agent-reviews.change', [
            'portal' => Portal::Admin, 'c' => $change->load('agent', 'requester'), 'admins' => AdminUser::pluck('name', 'id'),
            'canAct' => $request->user('admin')->hasRole('super', 'admin', 'reviewer'),
        ]);
    }

    public function document(Change $change): StreamedResponse
    {
        abort_unless($change->document_path && Storage::disk('local')->exists($change->document_path), 404);
        AuditLog::record('agent.change_document_viewed', request()->user('admin'), $change->agent, null, ['request' => $change->id]);
        $inline = $change->document_mime === 'application/pdf' || str_starts_with((string) $change->document_mime, 'image/');

        return Storage::disk('local')->response($change->document_path, $change->document_name,
            ['Content-Type' => $change->document_mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'], $inline ? 'inline' : 'attachment');
    }

    public function approve(Request $request, Change $change): RedirectResponse
    {
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:500']], [], ['comment' => 'コメント']);
        DB::transaction(function () use ($change, $data, $request) {
            $change = Change::lockForUpdate()->findOrFail($change->id);
            abort_unless($change->status === 'pending', 409);
            $agent = $change->agent;
            $plain = array_diff_key($change->fields, ['bank_account' => 1]);
            $before = $agent->only(array_keys($plain));
            $values = array_map(fn ($pair) => $pair[1], $plain);
            if (isset($change->fields['bank_account'])) {
                $values['bank_account'] = $change->bank_account;
            }
            $agent->update($values);
            $change->update(['status' => 'approved', 'comment' => $data['comment'] ?? null, 'decided_by' => $request->user('admin')->id, 'decided_at' => now()]);
            // The payout account is logged by name only, never its details.
            $mark = isset($change->fields['bank_account']) ? ['bank_account' => '（変更あり）'] : [];
            AuditLog::record('agent.change_approved', $request->user('admin'), $agent, $before + $mark, $agent->only(array_keys($plain)) + $mark);
        });
        $this->mail($change->fresh());

        return redirect()->route('admin.agent-changes.show', $change)->with('status', '承認し、代理店情報に反映しました。代理店にメールでお知らせしました。');
    }

    public function reject(Request $request, Change $change): RedirectResponse
    {
        abort_unless($change->status === 'pending', 409);
        $data = $request->validate(['comment' => ['required', 'string', 'max:500']], ['comment.required' => '却下するときは、代理店へのコメントを入力してください。'], ['comment' => 'コメント']);
        $change->update(['status' => 'rejected', 'comment' => $data['comment'], 'decided_by' => $request->user('admin')->id, 'decided_at' => now()]);
        AuditLog::record('agent.change_rejected', $request->user('admin'), $change->agent, null, ['request' => $change->id], $data['comment']);
        $this->mail($change);

        return redirect()->route('admin.agent-changes.show', $change)->with('status', '却下し、代理店にコメントをメールでお知らせしました。');
    }

    private function mail(Change $change): void
    {
        try {
            Mail::to($change->agent->email)->send(new AgentChangeRequestMail($change));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
