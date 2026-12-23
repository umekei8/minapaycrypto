<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BankDeposit;
use App\Models\BankImport;
use App\Services\Banking\Receivables;
use App\Services\Banking\Reconciler;
use App\Support\PaymentView;
use App\Support\Portal;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** 入金消込 (mockup a-zengin): upload a 全銀協 入出金取引明細 file, review the matches, link the rest by hand. */
class BankImportController extends Controller
{
    public function index(Request $request, Receivables $receivables, Reconciler $reconciler): View
    {
        $status = array_key_exists((string) $request->query('status'), BankDeposit::STATUS) ? $request->query('status') : null;
        $deposits = BankDeposit::query()->when($status, fn ($q) => $q->where('status', $status), fn ($q) => $q->whereIn('status', ['review', 'unmatched']))
            ->orderByDesc('booked_on')->orderByDesc('id')->simplePaginate(50)->withQueryString();
        $open = $receivables->open();

        return view('admin.bank-imports.index', [
            'portal' => Portal::Admin, 'deposits' => $deposits, 'status' => $status, 'open' => $open,
            'counts' => BankDeposit::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'imports' => BankImport::with('admin')->orderByDesc('id')->limit(10)->get(),
            'targets' => $deposits->getCollection()->mapWithKeys(fn ($d) => [$d->id => $d->target()]),
        ]);
    }

    public function store(Request $request, Reconciler $reconciler): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120']], [], ['file' => '入出金明細ファイル']);
        $file = $request->file('file');
        try {
            $import = $reconciler->import((string) file_get_contents($file->getRealPath()), $file->getClientOriginalName(), $request->user('admin'));
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        $skipped = $import->deposit_count - $import->new_count;

        return redirect()->route('admin.bank-imports.index')->with('status', "入金 {$import->deposit_count} 件（".PaymentView::yen($import->deposit_total).'）を読み込み、'
            ."{$import->matched_count} 件を自動で消し込みました。".($skipped ? "（{$skipped} 件は取り込み済みのため除外）" : '').'残りは下の一覧で確認してください。');
    }

    public function link(Request $request, BankDeposit $deposit, Reconciler $reconciler): RedirectResponse
    {
        abort_unless(in_array($deposit->status, ['review', 'unmatched'], true), 409);
        $data = $request->validate(['target' => ['required', 'regex:/^(fee|order|card|join|settlement):\d+$/']], ['target.regex' => '紐付け先を選んでください。'], ['target' => '紐付け先']);
        [$type, $id] = explode(':', $data['target']);
        if (! $reconciler->settle($deposit, ['type' => $type, 'id' => (int) $id], $request->user('admin'), 'admin')) {
            return back()->withErrors(['target' => '選んだ書類はすでに入金済みか、見つかりません。']);
        }

        return back()->with('status', '入金を紐付け、'.$deposit->booked_on->format('Y-m-d').' 付で入金済にしました。');
    }

    public function ignore(Request $request, BankDeposit $deposit): RedirectResponse
    {
        abort_unless(in_array($deposit->status, ['review', 'unmatched'], true), 409);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        $deposit->update(['status' => 'ignored', 'reason' => $data['reason'], 'target_type' => null, 'target_id' => null,
            'decided_by' => $request->user('admin')->id, 'decided_at' => now()]);
        AuditLog::record('bank_deposit.ignored', $request->user('admin'), $deposit, null, ['amount' => $deposit->amount], $data['reason']);

        return back()->with('status', '対象外にしました。');
    }

    /**
     * 照合を取り消す: a deposit matched to the wrong document. The document goes back to unpaid (where that is safe, see
     * Receivables::unpay) and the deposit back to 未照合, to be linked again or set aside.
     */
    public function unmatch(Request $request, BankDeposit $deposit, Receivables $receivables): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        $doc = $deposit->status === 'matched' ? $deposit->target() : null;
        if (! $doc) {
            return back()->with('error', '状態が変わったため操作できませんでした。画面を更新してください。');
        }
        try {
            $receivables->unpay($deposit->target_type, $doc, $data['reason'], $request->user('admin'));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', '照合を取り消しました。'.Receivables::TYPES[$deposit->target_type].' '.$doc->number.' を未入金に戻し、この入金を「未照合」にしました。');
    }

    public function restore(Request $request, BankDeposit $deposit): RedirectResponse
    {
        abort_unless($deposit->status === 'ignored', 409);
        $deposit->update(['status' => 'unmatched', 'reason' => null, 'decided_by' => null, 'decided_at' => null]);
        AuditLog::record('bank_deposit.restored', $request->user('admin'), $deposit);

        return back()->with('status', '未照合に戻しました。');
    }
}
