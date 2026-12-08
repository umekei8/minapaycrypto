<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AgentSettlement;
use App\Models\AuditLog;
use App\Models\MonthClose;
use App\Services\Agents\Settlements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 代理店精算: confirm a month, then record payouts made / shortfalls received. */
class AgentSettlementController extends Controller
{
    public function confirm(Request $request, Settlements $settlements): RedirectResponse
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m']]);
        if ($blockers = $settlements->blockers($data['period'])) {
            return back()->with('error', implode(' ', $blockers));
        }
        $created = $settlements->confirm($data['period'], $request->user('admin'));
        AuditLog::record('agent_settlement.confirmed', $request->user('admin'), null, null, ['period' => $data['period'], 'count' => count($created)]);

        return redirect()->route('admin.agent-rewards.index', ['period' => $data['period']])
            ->with('status', MonthClose::label($data['period']).'分を確定し、'.count($created).'件の精算書を発行して代理店にメールで通知しました。');
    }

    public function show(AgentSettlement $settlement): View
    {
        return view('admin.agent-settlements.show', ['s' => $settlement->load('agent')]);
    }

    public function paid(Request $request, AgentSettlement $settlement): RedirectResponse
    {
        abort_unless($settlement->status === 'unpaid', 409);
        $data = $request->validate(['paid_on' => ['required', 'date', 'before_or_equal:today'], 'payment_note' => ['nullable', 'string', 'max:255']],
            ['paid_on.before_or_equal' => ':attributeは今日以前の日付にしてください。'], ['paid_on' => $settlement->kind === 'payout' ? '振込日' : '入金日', 'payment_note' => 'メモ']);
        $settlement->update(['status' => 'paid'] + $data);
        AuditLog::record('agent_settlement.paid', $request->user('admin'), $settlement, ['status' => 'unpaid'], ['status' => 'paid'] + $data);

        return back()->with('status', $settlement->kind === 'payout' ? '振込済みにしました。' : '入金済みにしました。');
    }

    public function resend(Request $request, AgentSettlement $settlement, Settlements $settlements): RedirectResponse
    {
        $ok = $settlements->mail($settlement);
        AuditLog::record('agent_settlement.resent', $request->user('admin'), $settlement);

        return back()->with($ok ? 'status' : 'error', $ok ? '代理店にメールを再送しました。' : 'メールを送信できませんでした。');
    }
}
