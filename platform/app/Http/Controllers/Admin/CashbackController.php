<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantCashback;
use App\Models\MonthClose;
use App\Services\Agents\Rewards;
use App\Services\Agents\Settlements;
use App\Services\Billing\Cashbacks;
use App\Support\BankAccount;
use App\Support\PaymentView;
use App\Support\Portal;
use App\Support\Zengin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** キャッシュバック管理: estimates of a month, confirmation at month end, the transfer file and payouts made. */
class CashbackController extends Controller
{
    public function index(Request $request, Cashbacks $cashbacks): View
    {
        $periods = Rewards::periods();
        $period = in_array($request->query('period'), $periods, true) ? $request->query('period') : $periods[0];
        $statements = MerchantCashback::with('merchant')->where('period', $period)->orderBy('number')->get();
        $estimates = $cashbacks->pending($period)->map(fn (Merchant $m) => ['merchant' => $m] + $cashbacks->forMonth($m, $period));

        return view('admin.cashback.index', [
            'portal' => Portal::Admin, 'periods' => $periods, 'period' => $period, 'statements' => $statements, 'estimates' => $estimates,
            'blockers' => $cashbacks->blockers($period), 'min' => Cashbacks::minPayout(), 'dueOn' => Settlements::dueOn($period),
            'transfer' => self::transferRows($period), 'sourceReady' => ! in_array('', AgentSettlementController::source(), true),
            'canConfirm' => $request->user('admin')->hasRole('super', 'admin', 'accounting'),
        ]);
    }

    public function show(MerchantCashback $cashback): View
    {
        return view('admin.cashback.show', ['portal' => Portal::Admin, 'c' => $cashback->load('merchant')]);
    }

    public function confirm(Request $request, Cashbacks $cashbacks): RedirectResponse
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m']]);
        if ($blockers = $cashbacks->blockers($data['period'])) {
            return back()->with('error', implode(' ', $blockers));
        }
        $created = collect($cashbacks->confirm($data['period'], $request->user('admin')));
        AuditLog::record('cashback.confirmed', $request->user('admin'), null, null, ['period' => $data['period'], 'count' => $created->count(),
            'payout' => $created->where('status', 'unpaid')->sum('total_jpy')]);

        return redirect()->route('admin.cashback.index', ['period' => $data['period']])->with('status', MonthClose::label($data['period']).'分を確定しました（'
            .$created->count().'件・振込予定 '.$created->where('status', 'unpaid')->count().'件。振込予定の加盟店にはメールで通知しました）。');
    }

    /** Unpaid statements of a period: [in the transfer file, missing a usable bank account]. */
    public static function transferRows(string $period): array
    {
        $rows = MerchantCashback::with('merchant')->where('period', $period)->where('status', 'unpaid')->orderBy('number')->get();
        $ok = fn (MerchantCashback $c) => BankAccount::ready($c->merchant->bank_account);

        return [$rows->filter($ok)->values(), $rows->reject($ok)->values()];
    }

    /** 全銀形式 file of the period's unpaid cashbacks, to each merchant's current account. */
    public function transfer(Request $request): Response|RedirectResponse
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m'], 'transfer_on' => ['required', 'date', 'after_or_equal:today']],
            ['transfer_on.after_or_equal' => '振込指定日は今日以降の日付にしてください。'], ['transfer_on' => '振込指定日']);
        $source = AgentSettlementController::source();
        if (in_array('', $source, true)) {
            return back()->with('error', '振込元口座が未登録です。先に「振込元口座」を登録してください。');
        }
        [$rows, $missing] = self::transferRows($data['period']);
        if ($rows->isEmpty()) {
            return back()->with('error', '振込データに入れられる支払予定がありません。');
        }
        $file = Zengin::build($source, $rows->map(fn (MerchantCashback $c) => ['bank_code' => $c->merchant->bank_account['bank_code'],
            'branch_code' => $c->merchant->bank_account['branch_code'], 'type' => $c->merchant->bank_account['type'],
            'number' => $c->merchant->bank_account['number'], 'holder' => $c->merchant->bank_account['holder'], 'amount' => (int) $c->total_jpy])->all(),
            Carbon::parse($data['transfer_on']));
        AuditLog::record('cashback.transfer_file', $request->user('admin'), null, null, ['period' => $data['period'], 'transfer_on' => $data['transfer_on'],
            'count' => $rows->count(), 'total' => $rows->sum('total_jpy'), 'skipped' => $missing->pluck('number')->all()]);

        return response($file, 200, [
            'Content-Type' => 'text/plain; charset=Shift_JIS',
            'Content-Disposition' => 'attachment; filename="cashback-'.str_replace('-', '', $data['period']).'-'.str_replace('-', '', $data['transfer_on']).'.txt"',
        ]);
    }

    public function paidBulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'period' => ['required', 'date_format:Y-m'], 'ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'], 'payment_note' => ['nullable', 'string', 'max:255'],
        ], ['ids.required' => '振込済みにする明細を選んでください。', 'paid_on.before_or_equal' => ':attributeは今日以前の日付にしてください。'],
            ['paid_on' => '振込日', 'payment_note' => 'メモ']);
        $rows = MerchantCashback::where('period', $data['period'])->where('status', 'unpaid')->whereIn('id', $data['ids'])->get();
        if ($rows->isEmpty()) {
            return back()->with('error', '振込済みにできる明細がありません（すでに振込済みの可能性があります）。');
        }
        $values = ['status' => 'paid', 'paid_on' => $data['paid_on'], 'payment_note' => $data['payment_note'] ?? null];
        foreach ($rows as $c) {
            $c->update($values);
            AuditLog::record('cashback.paid', $request->user('admin'), $c, ['status' => 'unpaid'], $values);
        }

        return back()->with('status', $rows->count().'件を振込済みにしました（合計 '.PaymentView::yen($rows->sum('total_jpy')).'）。');
    }

    public function resend(Request $request, MerchantCashback $cashback, Cashbacks $cashbacks): RedirectResponse
    {
        abort_unless(in_array($cashback->status, ['unpaid', 'paid'], true), 409);
        $ok = $cashbacks->mail($cashback);
        AuditLog::record('cashback.resent', $request->user('admin'), $cashback);

        return back()->with($ok ? 'status' : 'error', $ok ? '加盟店にメールを再送しました。' : 'メールを送信できませんでした。');
    }
}
