<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentJoinFee;
use App\Models\AuditLog;
use App\Services\Agents\JoinFees;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 代理店加盟金の請求書: issue (when it was not issued at registration), show, record the payment, void, resend. */
class JoinFeeController extends Controller
{
    public function issue(Request $request, Agent $agent, JoinFees $fees): RedirectResponse
    {
        if ($blockers = $fees->blockers($agent)) {
            return back()->with('error', implode(' ', $blockers));
        }
        $fee = $fees->issue($agent, $request->user('admin'));

        return redirect()->route('admin.join-fees.show', $fee)->with('status', '加盟金の請求書を発行し、代理店にメールで通知しました。');
    }

    public function show(Request $request, AgentJoinFee $fee): View
    {
        return view('admin.join-fees.show', ['portal' => Portal::Admin, 'f' => $fee->load('agent', 'referrer'),
            'canAct' => $request->user('admin')->hasRole('super', 'admin', 'accounting')]);
    }

    public function paid(Request $request, AgentJoinFee $fee, JoinFees $fees): RedirectResponse
    {
        if ($fee->status !== 'unpaid') {
            return back()->with('error', JoinFees::STALE);
        }
        $data = $request->validate(['paid_on' => ['required', 'date', 'before_or_equal:today'], 'payment_note' => ['nullable', 'string', 'max:255']],
            ['paid_on.before_or_equal' => ':attributeは今日以前の日付にしてください。'], ['paid_on' => '入金日', 'payment_note' => 'メモ']);
        if (! $fees->markPaid($fee, $data['paid_on'], $data['payment_note'] ?? null, $request->user('admin'))) {
            return back()->with('error', JoinFees::STALE);
        }
        $fee->refresh();

        return back()->with('status', '入金済みにしました。'.($fee->referral_amount !== null ? '紹介元の代理店に紹介報酬 ¥'.number_format($fee->referral_amount).' を'.$fee->paid_on->format('Y年n月').'分として計上します。' : ''));
    }

    public function void(Request $request, AgentJoinFee $fee, JoinFees $fees): RedirectResponse
    {
        if ($fee->status !== 'unpaid') {
            return back()->with('error', JoinFees::STALE);
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '取消の理由']);
        if (! $fees->void($fee, $data['reason'], $request->user('admin'))) {
            return back()->with('error', JoinFees::STALE);
        }

        return back()->with('status', '請求書を取り消しました。');
    }

    public function resend(Request $request, AgentJoinFee $fee, JoinFees $fees): RedirectResponse
    {
        abort_unless($fee->status === 'unpaid', 409);
        $ok = $fees->mail($fee);
        AuditLog::record('agent_join_fee.resent', $request->user('admin'), $fee);

        return back()->with($ok ? 'status' : 'error', $ok ? '代理店にメールを再送しました。' : 'メールを送信できませんでした。');
    }
}
