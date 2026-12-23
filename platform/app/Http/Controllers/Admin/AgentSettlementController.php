<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentSettlement;
use App\Models\AuditLog;
use App\Models\MonthClose;
use App\Models\Setting;
use App\Services\Agents\AlreadyConfirmed;
use App\Services\Agents\Rewards;
use App\Services\Agents\Settlements;
use App\Support\BankAccount;
use App\Support\Input;
use App\Support\PaymentView;
use App\Support\Portal;
use App\Support\Zengin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** 代理店精算: confirm a month, make the transfer file (全銀), record payouts made / shortfalls received. */
class AgentSettlementController extends Controller
{
    public const SOURCE_FIELDS = ['requester_code' => '委託者コード（10桁）', 'requester_name' => '委託者名（カナ）', 'bank_code' => '金融機関コード（4桁）',
        'bank_name' => '金融機関名（カナ）', 'branch_code' => '支店コード（3桁）', 'branch_name' => '支店名（カナ）', 'type' => '預金種目', 'number' => '口座番号（7桁）'];

    /** The operator's account the rewards are paid from (振込元口座). */
    public static function source(): array
    {
        return array_merge(array_fill_keys(array_keys(self::SOURCE_FIELDS), ''), (array) Setting::get('transfer_source', []));
    }

    public function editSource(): View
    {
        return view('admin.agent-settlements.source', ['portal' => Portal::Admin, 'source' => self::source()]);
    }

    public function updateSource(Request $request): RedirectResponse
    {
        $kana = fn (int $max) => function ($a, $v, $fail) use ($max) {
            $k = Zengin::kana((string) $v);
            if ($k === null || strlen((string) mb_convert_encoding($k, 'SJIS-win', 'UTF-8')) > $max) {
                $fail(":attributeは、カナ・英数字と ( ) . - / , で{$max}文字以内（半角換算）で入力してください。");
            }
        };
        $request->merge(['number' => Input::digits((string) $request->input('number')) ?: null]);   // account number; the other codes by NormalizeInput
        $data = $request->validate([
            'requester_code' => ['required', 'regex:/^\d{10}$/'], 'requester_name' => ['required', 'string', $kana(40)],
            'bank_code' => ['required', 'regex:/^\d{4}$/'], 'bank_name' => ['required', 'string', $kana(15)],
            'branch_code' => ['required', 'regex:/^\d{3}$/'], 'branch_name' => ['required', 'string', $kana(15)],
            'type' => ['required', Rule::in(array_keys(Agent::BANK_TYPES))], 'number' => ['required', 'regex:/^\d{7}$/'],
        ], ['regex' => ':attributeの桁数・形式が正しくありません。'], self::SOURCE_FIELDS);
        foreach (['requester_name', 'bank_name', 'branch_name'] as $k) {
            $data[$k] = Zengin::kana($data[$k]);
        }
        $before = (array) Setting::get('transfer_source', []);
        Setting::updateOrCreate(['key' => 'transfer_source'], ['value' => $data]);
        // Account details are not written to the audit log in full: only which fields changed.
        AuditLog::record('settings.transfer_source', $request->user('admin'), null, null, ['changed' => array_keys(array_diff_assoc($data, $before))]);

        return redirect()->route('admin.agent-rewards.index')->with('status', '振込元口座を保存しました。');
    }

    /** Payouts of a period still to be paid, split into those in the file and those missing bank details. */
    public static function transferRows(string $period): array
    {
        $rows = AgentSettlement::with('agent')->where('period', $period)->where('kind', 'payout')->where('status', 'unpaid')->orderBy('number')->get();
        $ok = fn (AgentSettlement $s) => BankAccount::ready($s->agent->bank_account);

        return [$rows->filter($ok)->values(), $rows->reject($ok)->values()];
    }

    /** 全銀形式 file of the period's unpaid payouts (current bank details of each agent). */
    public function transfer(Request $request): Response|RedirectResponse
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m'], 'transfer_on' => ['required', 'date', 'after_or_equal:today']],
            ['transfer_on.after_or_equal' => '振込指定日は今日以降の日付にしてください。'], ['transfer_on' => '振込指定日']);
        $source = self::source();
        if (in_array('', $source, true)) {
            return back()->with('error', '振込元口座が未登録です。先に「振込元口座」を登録してください。');
        }
        [$rows, $missing] = self::transferRows($data['period']);
        if ($rows->isEmpty()) {
            return back()->with('error', '振込データに入れられる支払予定がありません。');
        }
        $file = Zengin::build($source, $rows->map(fn (AgentSettlement $s) => [
            'bank_code' => $s->agent->bank_account['bank_code'], 'branch_code' => $s->agent->bank_account['branch_code'],
            'type' => $s->agent->bank_account['type'], 'number' => $s->agent->bank_account['number'],
            'holder' => $s->agent->bank_account['holder'], 'amount' => $s->amount(),
        ])->all(), Carbon::parse($data['transfer_on']));
        AuditLog::record('agent_settlement.transfer_file', $request->user('admin'), null, null,
            ['period' => $data['period'], 'transfer_on' => $data['transfer_on'], 'count' => $rows->count(), 'total' => $rows->sum(fn ($s) => $s->amount()),
                'skipped' => $missing->pluck('number')->all()]);

        return response($file, 200, [
            'Content-Type' => 'text/plain; charset=Shift_JIS',
            'Content-Disposition' => 'attachment; filename="sogofurikomi-'.str_replace('-', '', $data['period']).'-'.str_replace('-', '', $data['transfer_on']).'.txt"',
        ]);
    }

    public function confirm(Request $request, Settlements $settlements): RedirectResponse
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m']]);
        if ($blockers = $settlements->blockers($data['period'])) {
            return back()->with('error', implode(' ', $blockers));
        }
        $done = fn () => redirect()->route('admin.agent-rewards.index', ['period' => $data['period']])->with('error', MonthClose::label($data['period']).'分は確定済みです。');
        try {
            $created = $settlements->confirm($data['period'], $request->user('admin'));
        } catch (AlreadyConfirmed) {
            return $done();
        }
        if (! $created && AgentSettlement::where('period', $data['period'])->exists()) {
            return $done();   // a second click after the first one went through
        }
        AuditLog::record('agent_settlement.confirmed', $request->user('admin'), null, null, ['period' => $data['period'], 'count' => count($created)]);

        return redirect()->route('admin.agent-rewards.index', ['period' => $data['period']])
            ->with('status', MonthClose::label($data['period']).'分を確定し、'.count($created).'件の精算書を発行して代理店にメールで通知しました。');
    }

    public function show(AgentSettlement $settlement, Rewards $rewards): View
    {
        // Shipments / join fees dated in the month but registered after the confirmation (paid with the next open month).
        return view('admin.agent-settlements.show', ['s' => $settlement->load('agent'), 'later' => $rewards->forMonth($settlement->agent, $settlement->period)['later']]);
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

    /** Marks several payouts of one month as transferred at once (after the bank processed the file). */
    public function paidBulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
            'ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'], 'payment_note' => ['nullable', 'string', 'max:255'],
        ], ['ids.required' => '振込済みにする精算書を選んでください。', 'paid_on.before_or_equal' => ':attributeは今日以前の日付にしてください。'],
            ['paid_on' => '振込日', 'payment_note' => 'メモ']);
        $rows = AgentSettlement::where('period', $data['period'])->where('kind', 'payout')->where('status', 'unpaid')->whereIn('id', $data['ids'])->get();
        if ($rows->isEmpty()) {
            return back()->with('error', '振込済みにできる精算書がありません（すでに振込済みの可能性があります）。');
        }
        $values = ['status' => 'paid', 'paid_on' => $data['paid_on'], 'payment_note' => $data['payment_note'] ?? null];
        foreach ($rows as $s) {
            $s->update($values);
            AuditLog::record('agent_settlement.paid', $request->user('admin'), $s, ['status' => 'unpaid'], $values + ['bulk' => true]);
        }

        return back()->with('status', $rows->count().'件の精算書を振込済みにしました（合計 '.PaymentView::yen($rows->sum(fn ($s) => $s->amount())).'）。');
    }

    public function resend(Request $request, AgentSettlement $settlement, Settlements $settlements): RedirectResponse
    {
        $ok = $settlements->mail($settlement);
        AuditLog::record('agent_settlement.resent', $request->user('admin'), $settlement);

        return back()->with($ok ? 'status' : 'error', $ok ? '代理店にメールを再送しました。' : 'メールを送信できませんでした。');
    }
}
