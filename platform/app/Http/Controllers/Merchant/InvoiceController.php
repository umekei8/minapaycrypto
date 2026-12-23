<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\Merchant;
use App\Models\MerchantInvoice;
use App\Models\MerchantWallet;
use App\Services\Merchants\OnlineFees;
use App\Services\Payments\MerchantInvoices;
use App\Services\Payments\PaymentService;
use App\Services\Webhooks\Events;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** 請求書決済 (merchant): drafts, issuing by mail, resending, voiding and copying invoices. */
class InvoiceController extends Controller
{
    private const LABELS = [
        'customer_name' => '会社名・氏名', 'honorific' => '敬称', 'customer_contact' => 'ご担当者', 'customer_email' => 'メールアドレス', 'locale' => 'メールの言語',
        'customer_address' => '住所', 'title' => '件名', 'issued_on' => '発行日', 'due_on' => '支払期限',
        'registration_number' => '登録番号', 'notes' => '備考', 'price_mode' => '単価の入力', 'lines' => '明細',
        'lines.*.description' => '品目', 'lines.*.quantity' => '数量', 'lines.*.unit_price' => '単価', 'lines.*.tax_rate' => '税率',
    ];

    public function index(Request $request): View
    {
        $merchant = $request->user('merchant')->merchant;
        $all = MerchantInvoice::with('payments:id,merchant_invoice_id,status')->where('merchant_id', $merchant->id)
            ->orderByRaw('issued_at is null desc')->orderByDesc('issued_at')->orderByDesc('id')->get();
        $all->each(fn (MerchantInvoice $i) => $i->setAttribute('state', $i->status()));
        $status = array_key_exists((string) $request->query('status'), MerchantInvoice::STATUS) ? $request->query('status') : null;
        $rows = $status ? $all->where('state', $status)->values() : $all;
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('merchant.invoices.index', [
            'status' => $status, 'total' => $all->count(), 'counts' => $all->countBy('state'),
            'invoices' => (new LengthAwarePaginator($rows->forPage($page, 30)->values(), $rows->count(), 30, $page, ['path' => $request->url()]))->withQueryString(),
            'blocker' => $this->blocker($merchant),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $merchant = $request->user('merchant')->merchant;
        if ($blocker = $this->blocker($merchant)) {
            return redirect()->route('merchant.invoices.index')->with('error', $blocker);
        }
        $last = MerchantInvoice::where('merchant_id', $merchant->id)->whereNotNull('registration_number')->latest('id')->value('registration_number');

        return view('merchant.invoices.form', ['invoice' => new MerchantInvoice([
            'honorific' => '御中', 'price_mode' => 'excl', 'due_on' => today()->addDays(14), 'registration_number' => $last,
            'lines' => [['description' => '', 'quantity' => 1, 'unit_price' => '', 'tax_rate' => '10']],
        ]), 'merchant' => $merchant]);
    }

    public function store(Request $request, MerchantInvoices $invoices): RedirectResponse
    {
        $user = $request->user('merchant');
        if ($blocker = $this->blocker($user->merchant)) {
            return back()->with('error', $blocker);
        }
        $data = $this->validated($request);
        $invoice = $invoices->save($user->merchant, $data, $user);
        AuditLog::record('merchant_invoice.created', $user, $invoice, null, ['total_jpy' => $invoice->total_jpy]);

        return $this->after($request, $invoice, $invoices, $data['action']);
    }

    public function show(Request $request, MerchantInvoice $invoice): View
    {
        $this->own($request, $invoice);

        return view('merchant.invoices.show', [
            'invoice' => $invoice, 'state' => $invoice->status(), 'payments' => $invoice->payments()->latest('id')->get(),
            'quote' => PaymentService::quote($invoice->total_jpy, $invoice->merchant->fee_payer),
        ]);
    }

    public function edit(Request $request, MerchantInvoice $invoice): View
    {
        $this->own($request, $invoice);
        abort_unless($invoice->issued_at === null, 409);

        return view('merchant.invoices.form', ['invoice' => $invoice, 'merchant' => $invoice->merchant]);
    }

    public function update(Request $request, MerchantInvoice $invoice, MerchantInvoices $invoices): RedirectResponse
    {
        $this->own($request, $invoice);
        abort_unless($invoice->issued_at === null, 409);
        $data = $this->validated($request);
        $invoices->save($invoice->merchant, $data, $request->user('merchant'), $invoice);
        AuditLog::record('merchant_invoice.updated', $request->user('merchant'), $invoice, null, ['total_jpy' => $invoice->total_jpy]);

        return $this->after($request, $invoice, $invoices, $data['action']);
    }

    public function issue(Request $request, MerchantInvoice $invoice, MerchantInvoices $invoices): RedirectResponse
    {
        $this->own($request, $invoice);
        abort_unless($invoice->issued_at === null, 409);
        if ($invoice->due_on->lt(today())) {
            return back()->with('error', '支払期限が過ぎています。「編集」で支払期限を直してから発行してください。');
        }

        return $this->after($request, $invoice, $invoices, 'issue');
    }

    public function resend(Request $request, MerchantInvoice $invoice, MerchantInvoices $invoices): RedirectResponse
    {
        $this->own($request, $invoice);
        abort_unless($invoice->acceptsPayments(), 409);
        $invoices->send($invoice);
        AuditLog::record('merchant_invoice.sent', $request->user('merchant'), $invoice);

        return back()->with('status', '請求書のメールを再送しました。');
    }

    public function void(Request $request, MerchantInvoice $invoice): RedirectResponse
    {
        $this->own($request, $invoice);
        abort_unless(in_array($invoice->status(), ['sent', 'overdue', 'paying'], true), 409);
        $invoice->update(['voided_at' => now()]);
        AuditLog::record('merchant_invoice.voided', $request->user('merchant'), $invoice);
        app(Events::class)->invoice($invoice, 'invoice.voided');

        return back()->with('status', '請求書を取り消しました。お客様はこの請求書から支払えなくなります（支払い中の決済はそのまま処理されます）。');
    }

    public function destroy(Request $request, MerchantInvoice $invoice): RedirectResponse
    {
        $this->own($request, $invoice);
        abort_unless($invoice->issued_at === null, 409);
        $invoice->delete();
        AuditLog::record('merchant_invoice.deleted', $request->user('merchant'), $invoice);

        return redirect()->route('merchant.invoices.index')->with('status', '下書きを削除しました。');
    }

    public function duplicate(Request $request, MerchantInvoice $invoice, MerchantInvoices $invoices): RedirectResponse
    {
        $this->own($request, $invoice);
        abort_if($invoice->issued_at === null, 409);   // the screen offers it on issued invoices only; a draft is edited instead
        $copy = $invoices->duplicate($invoice, $request->user('merchant'));
        AuditLog::record('merchant_invoice.created', $request->user('merchant'), $copy, null, ['copied_from' => $invoice->id]);

        return redirect()->route('merchant.invoices.edit', $copy)->with('status', '複製して下書きを作りました。内容と日付を確認してください。');
    }

    private function after(Request $request, MerchantInvoice $invoice, MerchantInvoices $invoices, string $action): RedirectResponse
    {
        if ($action !== 'issue') {
            return redirect()->route('merchant.invoices.show', $invoice)->with('status', '下書きを保存しました。');
        }
        if ($blocker = $this->blocker($invoice->merchant)) {
            return redirect()->route('merchant.invoices.show', $invoice)->with('error', $blocker.'（内容は下書きとして保存しています）');
        }
        $invoice = $invoices->issue($invoice);
        AuditLog::record('merchant_invoice.issued', $request->user('merchant'), $invoice, null, ['number' => $invoice->number, 'total_jpy' => $invoice->total_jpy]);

        return redirect()->route('merchant.invoices.show', $invoice)
            ->with('status', '請求書 '.$invoice->number.' を発行し、'.$invoice->maskedEmail().' にメールで送信しました。');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        // Rows left completely blank in the form are ignored.
        $lines = collect($request->input('lines', []))->filter(fn ($l) => is_array($l)
            && collect([$l['description'] ?? '', $l['unit_price'] ?? ''])->contains(fn ($v) => trim((string) $v) !== ''))->values()->all();
        $input = ['registration_number' => strtoupper(trim((string) $request->input('registration_number'))) ?: null, 'lines' => $lines] + $request->all();
        $data = Validator::make($input, [
            'customer_name' => ['required', 'string', 'max:100'],
            'honorific' => ['required', Rule::in(MerchantInvoice::HONORIFICS)],
            'customer_contact' => ['nullable', 'string', 'max:60'],
            'customer_email' => ['required', 'email:rfc', 'max:254'],
            'locale' => ['sometimes', Rule::in(['ja', 'en'])],
            'customer_address' => ['nullable', 'string', 'max:200'],
            'title' => ['required', 'string', 'max:100'],
            'issued_on' => ['nullable', 'date'],
            'due_on' => ['required', 'date', 'after_or_equal:today'],
            'registration_number' => ['nullable', 'regex:/^T\d{13}$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'price_mode' => ['required', Rule::in(array_keys(MerchantInvoice::PRICE_MODES))],
            'lines' => ['required', 'array', 'min:1', 'max:'.MerchantInvoice::MAX_LINES],
            'lines.*.description' => ['required', 'string', 'max:100'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:99999'],
            'lines.*.unit_price' => ['required', 'integer', 'min:0', 'max:'.PaymentService::MAX_AMOUNT_JPY],
            'lines.*.tax_rate' => ['required', Rule::in(array_keys(MerchantInvoice::TAX_RATES))],
            'action' => ['required', Rule::in(['draft', 'issue'])],
        ], [
            'registration_number.regex' => '登録番号は「T」と13桁の数字で入力してください。',
            'lines.required' => '明細を1行以上入力してください。',
            'due_on.after_or_equal' => '支払期限は今日以降の日付にしてください。',
        ], self::LABELS)->validate();
        $data['lines'] = array_map(fn ($l) => [
            'description' => $l['description'], 'quantity' => (int) $l['quantity'],
            'unit_price' => (int) $l['unit_price'], 'tax_rate' => (string) $l['tax_rate'],
        ], $data['lines']);
        $total = MerchantInvoice::totals($data['lines'], $data['price_mode'])['total_jpy'];
        if ($total < 1 || $total > PaymentService::MAX_AMOUNT_JPY) {
            throw ValidationException::withMessages(['lines' => '合計金額は1円以上、'.number_format(PaymentService::MAX_AMOUNT_JPY).'円以下にしてください。']);
        }

        return $data;
    }

    /** Why invoices cannot be issued now, or null. */
    private function blocker(Merchant $merchant): ?string
    {
        if (! $merchant->isActive()) {
            return '加盟店が停止中のため、請求書を発行できません。';
        }
        if (! $merchant->usesOnline()) {
            return 'オンライン決済のご利用がない契約です。ご利用をご希望の場合は、サポートまでお問い合わせください。';
        }
        if ($merchant->liveBlocked()) {
            return OnlineFees::PORTAL_MESSAGE;
        }
        $payable = Currency::where('enabled', true)->whereIn('code', $merchant->enabled_currencies ?? [])->pluck('code')
            ->filter(fn ($c) => MerchantWallet::activeFor($merchant->id, $c) !== null);

        return $payable->isEmpty() ? '受取ウォレットが登録されていないため、請求書を発行できません。先に「ウォレット管理」で登録してください。' : null;
    }

    private function own(Request $request, MerchantInvoice $invoice): void
    {
        abort_unless($invoice->merchant_id === $request->user('merchant')->merchant_id, 404);
    }
}
