<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use App\Models\MonthClose;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Services\Banking\Receivables;
use App\Services\Billing\FeeBilling;
use App\Support\Input;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Month-end rate confirmation, fee invoices and manual payment matching. */
class FeeInvoiceController extends Controller
{
    public function index(Request $request, FeeBilling $billing): View
    {
        $last = now()->subMonthNoOverflow()->format('Y-m');
        $close = MonthClose::where('period', $last)->first();
        $status = in_array($request->query('status'), ['unpaid', 'overdue', 'dunning', 'suspend', 'paid', 'void'], true) ? $request->query('status') : null;
        $merchant = Input::partnerCode((string) $request->query('merchant')) ?: null;
        $base = FeeInvoice::query()->when($merchant, fn ($q, $v) => $q->whereIn('merchant_id', Merchant::where('code', $v)->select('id')));
        $overdue = fn ($q) => $q->where('status', 'unpaid')->where('due_on', '<', today());
        $filters = ['overdue' => $overdue, 'dunning' => fn ($q) => FeeInvoice::filterDunning($q), 'suspend' => fn ($q) => FeeInvoice::filterSuspensionReview($q)];

        return view('admin.fee-invoices.index', [
            'portal' => Portal::Admin, 'period' => $last, 'close' => $close,
            'preview' => $close && ! $close->isConfirmed() ? $this->preview($billing, $close) : null,
            'blockers' => $close && ! $close->isConfirmed() ? $billing->blockers($close) : [],
            'issuer' => $billing->issuer(),
            'canClose' => $request->user('admin')->hasRole('super', 'admin', 'accounting'),
            'canIssuer' => $request->user('admin')->hasRole('super', 'admin'),
            'status' => $status, 'merchant' => $merchant,
            'counts' => [
                'all' => (clone $base)->count(), 'unpaid' => (clone $base)->where('status', 'unpaid')->count(),
                'overdue' => $overdue(clone $base)->count(), 'dunning' => $filters['dunning'](clone $base)->count(),
                'suspend' => $filters['suspend'](clone $base)->count(), 'paid' => (clone $base)->where('status', 'paid')->count(),
                'void' => (clone $base)->where('status', 'void')->count(),
            ],
            'invoices' => (clone $base)->with('merchant')
                ->when(isset($filters[$status]), fn ($q) => $filters[$status]($q), fn ($q) => $q->when($status, fn ($q, $s) => $q->where('status', $s)))
                ->orderByDesc('period')->orderBy('number')->simplePaginate(50)->withQueryString(),
            'closes' => MonthClose::where('status', 'confirmed')->orderByDesc('period')->limit(12)->get(),
        ]);
    }

    /** Invoice count and total the draft would issue. */
    private function preview(FeeBilling $billing, MonthClose $close): array
    {
        $count = 0;
        $total = 0;
        $tax = (string) TaxRate::inForceOn(MonthClose::range($close->period)[1]->subDay())->firstOrFail()->rate;
        foreach ($billing->billables($close->period) as $b) {
            $p = $billing->price($b['lines'], $close->rates, $tax, $b['online_monthly']);
            if ($p['total'] > 0) {
                $count++;
                $total += $p['total'];
            }
        }

        return ['count' => $count, 'total' => $total];
    }

    public function prepare(Request $request, FeeBilling $billing): RedirectResponse
    {
        $period = now()->subMonthNoOverflow()->format('Y-m');
        if (MonthClose::where('period', $period)->where('status', 'confirmed')->exists()) {
            return back()->withErrors(['close' => MonthClose::label($period).'分はすでに確定しています。']);
        }
        $billing->prepare($period);
        AuditLog::record('month_close.rates_fetched', $request->user('admin'), MonthClose::where('period', $period)->first());

        return back()->with('status', 'レートを取得しました。取得した時刻と値を確認してから確定してください。');
    }

    public function confirm(Request $request, MonthClose $close, FeeBilling $billing): RedirectResponse
    {
        if ($close->isConfirmed()) {
            return back()->withErrors(['close' => 'すでに確定しています。']);
        }
        if ($blockers = $billing->blockers($close)) {
            return back()->withErrors(['close' => implode(' ', $blockers)]);
        }
        $invoices = $billing->confirm($close, $request->user('admin'));

        return back()->with('status', MonthClose::label($close->period).'分のレートを確定し、請求書を'.count($invoices).'件発行しました。');
    }

    public function show(FeeInvoice $invoice): View
    {
        return view('admin.fee-invoices.show', ['portal' => Portal::Admin, 'inv' => $invoice,
            'logs' => AuditLog::where('subject_type', 'FeeInvoice')->where('subject_id', $invoice->id)->orderBy('id')->get(),
            'canEdit' => request()->user('admin')->hasRole('super', 'admin', 'accounting')]);
    }

    public function markPaid(Request $request, FeeInvoice $invoice): RedirectResponse
    {
        $data = $request->validate(['paid_on' => ['required', 'date', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:255']],
            [], ['paid_on' => '入金日', 'note' => 'メモ']);
        abort_unless(app(Receivables::class)->pay('fee', $invoice, $data['paid_on'], $data['note'] ?? null, $request->user('admin')), 409);

        return back()->with('status', '入金済にしました。');
    }

    public function markUnpaid(Request $request, FeeInvoice $invoice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        try {
            // Also returns a bank deposit matched to this invoice to 未照合 (Receivables::unpay).
            $deposits = app(Receivables::class)->unpay('fee', $invoice, $data['reason'], $request->user('admin'));
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', '未入金に戻しました。'.($deposits ? '紐付いていた入金は入金消込で「未照合」に戻しました。' : ''));
    }

    /** 取消: an unpaid invoice that should not be collected (e.g. waived). It leaves dunning, bank matching and revenue. */
    public function void(Request $request, FeeInvoice $invoice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '取消の理由']);
        $done = FeeInvoice::whereKey($invoice->id)->where('status', 'unpaid')->update(['status' => 'void']);
        abort_unless($done === 1, 409);
        AuditLog::record('fee_invoice.voided', $request->user('admin'), $invoice, ['status' => 'unpaid'], ['status' => 'void'], $data['reason']);

        return back()->with('status', '請求書を取り消しました。');
    }

    /** 再発行: a new invoice for the same month in place of a voided one (see FeeBilling::reissue). */
    public function reissue(Request $request, FeeInvoice $invoice, FeeBilling $billing): RedirectResponse
    {
        $data = $request->validate(['due_on' => ['required', 'date', 'after_or_equal:today'], 'reason' => ['required', 'string', 'max:255']],
            [], ['due_on' => '支払期限', 'reason' => '再発行の理由']);
        try {
            $new = $billing->reissue($invoice, $data['due_on'], $request->user('admin'), $data['reason']);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['reissue' => $e->getMessage()]);
        }

        return redirect()->route('admin.fee-invoices.show', $new)
            ->with('status', '請求書を再発行しました（'.$new->number.'）。'.($new->mailed_at ? '加盟店にメールで送りました。' : 'メールは送れませんでした。「メールを再送」でお送りください。'));
    }

    public function resend(Request $request, FeeInvoice $invoice, FeeBilling $billing): RedirectResponse
    {
        abort_if($invoice->status === 'void', 409);
        $ok = $billing->mail($invoice);
        AuditLog::record('fee_invoice.mailed', $request->user('admin'), $invoice);

        return $ok ? back()->with('status', '請求書のメールを再送しました。') : back()->withErrors(['mail' => 'メールを送信できませんでした。']);
    }

    public function editIssuer(FeeBilling $billing): View
    {
        return view('admin.fee-invoices.issuer', ['portal' => Portal::Admin, 'issuer' => $billing->issuer()]);
    }

    public function updateIssuer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company' => ['required', 'string', 'max:100'],
            'postal' => ['required', 'regex:/^\d{3}-\d{4}$/'],
            'address' => ['required', 'string', 'max:200'],
            'registration_number' => ['required', 'regex:/^T\d{13}$/'],
            'bank' => ['required', 'string', 'max:200'],
        ], ['registration_number.regex' => '登録番号は「T」と13桁の数字で入力してください。', 'postal.regex' => '郵便番号は 123-4567 の形式で入力してください。'],
            array_combine(array_keys(FeeBilling::ISSUER_FIELDS), array_values(FeeBilling::ISSUER_FIELDS)));
        $before = (array) Setting::get('invoice_issuer', []);
        Setting::updateOrCreate(['key' => 'invoice_issuer'], ['value' => $data]);
        AuditLog::record('settings.invoice_issuer', $request->user('admin'), null, $before, $data);

        return redirect()->route('admin.fee-invoices.index')->with('status', '請求書の発行元を保存しました（発行済みの請求書は変わりません）。');
    }
}
