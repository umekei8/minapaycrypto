<?php

namespace App\Http\Controllers\Api;

use App\Http\Api\ApiError;
use App\Http\Api\NotBoolean;
use App\Http\Presenters\InvoicePresenter;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\MerchantInvoice;
use App\Models\MerchantWallet;
use App\Services\Merchants\OnlineFees;
use App\Services\Payments\MerchantInvoices;
use App\Services\Payments\PaymentService;
use App\Services\Webhooks\Events;
use App\Support\ExactId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
/**
 * Invoices (請求書決済) through the API: draft → open (finalized: numbered, payable page) → paid / void.
 * The same invoices as the portal's. Test keys make test invoices: TEST-… numbers, no e-mail,
 * test payments. The printable invoice is the hosted_invoice_url page (print or save as PDF there).
 */
use Illuminate\Validation\Rule;
use Throwable;

class V1InvoicesController extends V1Controller
{
    public function store(Request $request, MerchantInvoices $invoices): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $invoices) {
            $data = $this->validated($request, true);
            if ($data instanceof JsonResponse) {
                return $data;
            }
            $key = $request->attributes->get('api_key');
            $invoice = $invoices->save($this->merchant($request), $data, $key, null, $this->livemode($request));
            AuditLog::record('merchant_invoice.created', $key, $invoice, null, ['total_jpy' => $invoice->total_jpy]);
            if ($data['send'] ?? false) {
                if ($error = $this->finalizeError($request, $invoice)) {
                    return $error;   // the draft stays (it can be finalized later)
                }
                $invoice = $this->issueNow($request, $invoices, $invoice, false);
                try {
                    $invoices->send($invoice);
                } catch (Throwable $e) {
                    // The invoice is issued: answer 201 with sent_at null (send it again with /send) rather than an
                    // error a retry would turn into a second invoice.
                    report($e);
                }
            }

            return response()->json(InvoicePresenter::present($invoice->fresh()), 201);
        });
    }

    public function index(Request $request): JsonResponse
    {
        $v = Validator::make($request->query(), [
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'], 'starting_after' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', Rule::in(['draft', 'open', 'paid', 'void'])],
        ]);
        if ($v->fails()) {
            return ApiError::validation($v);
        }
        $q = $this->invoices($request);
        if ($cursor = $request->query('starting_after')) {
            $after = $this->invoices($request)->where('public_id', $cursor)->value('id');
            if (! $after) {
                return ApiError::make('resource_missing', 'starting_after に指定した請求書が見つかりません。', 404, 'starting_after');
            }
            $q->where('id', '<', $after);
        }
        $limit = (int) $request->query('limit', 20);
        $status = $request->query('status');
        // Status comes from the payments, so filter while reading newest first, 100 at a time, and stop at one past the page.
        $rows = $q->with('payments:id,merchant_invoice_id,status')->lazyByIdDesc(100)
            ->filter(fn ($i) => ! $status || InvoicePresenter::status($i) === $status)->take($limit + 1)->values()->collect();

        return response()->json(['object' => 'list', 'data' => $rows->take($limit)->map(fn ($i) => InvoicePresenter::present($i))->values(),
            'has_more' => $rows->count() > $limit, 'url' => '/v1/invoices']);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $i = $this->invoice($request, $id);

        return $i ? response()->json(InvoicePresenter::present($i)) : $this->missing($id);
    }

    /** Drafts only: the fields given replace the old ones (lines as a whole). */
    public function update(Request $request, string $id, MerchantInvoices $invoices): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $id, $invoices) {
            $i = $this->invoice($request, $id);
            if (! $i) {
                return $this->missing($id);
            }
            if ($i->issued_at !== null) {
                return ApiError::make('invoice_not_draft', '確定した請求書は変更できません。無効化して作り直してください。', 422);
            }
            $data = $this->validated($request, false, $i);
            if ($data instanceof JsonResponse) {
                return $data;
            }
            $i = $invoices->save($i->merchant, $data, $request->attributes->get('api_key'), $i);
            AuditLog::record('merchant_invoice.updated', $request->attributes->get('api_key'), $i, null, ['total_jpy' => $i->total_jpy]);

            return response()->json(InvoicePresenter::present($i->fresh()));
        });
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $i = $this->invoice($request, $id);
        if (! $i) {
            return $this->missing($id);
        }
        if ($i->issued_at !== null) {
            return ApiError::make('invoice_not_draft', '削除できるのは下書きだけです。確定した請求書は無効化してください。', 422);
        }
        $i->delete();
        AuditLog::record('merchant_invoice.deleted', $request->attributes->get('api_key'), $i);

        return response()->json(['id' => $i->public_id, 'object' => 'invoice', 'deleted' => true]);
    }

    /** Draft → open without e-mail (number and payable page). */
    public function finalize(Request $request, string $id, MerchantInvoices $invoices): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $id, $invoices) {
            $i = $this->invoice($request, $id);
            if (! $i) {
                return $this->missing($id);
            }
            if ($i->issued_at !== null) {
                return ApiError::make('invoice_not_draft', 'この請求書はすでに確定しています。', 422);
            }
            if ($error = $this->finalizeError($request, $i)) {
                return $error;
            }

            return response()->json(InvoicePresenter::present($this->issueNow($request, $invoices, $i, false)));
        });
    }

    /** E-mails the invoice to the customer (finalizing a draft first). Test invoices are not mailed. */
    public function send(Request $request, string $id, MerchantInvoices $invoices): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $id, $invoices) {
            $i = $this->invoice($request, $id);
            if (! $i) {
                return $this->missing($id);
            }
            if ($i->issued_at === null) {
                if ($error = $this->finalizeError($request, $i)) {
                    return $error;
                }

                return response()->json(InvoicePresenter::present($this->issueNow($request, $invoices, $i, true)));
            }
            if (! $i->acceptsPayments()) {
                return ApiError::make('invoice_not_open', '支払い待ちの請求書だけ送付できます（支払い済み・無効化済み・決済処理中は不可）。', 422);
            }
            $invoices->send($i);
            AuditLog::record('merchant_invoice.sent', $request->attributes->get('api_key'), $i);

            return response()->json(InvoicePresenter::present($i->fresh()));
        });
    }

    /** Open invoices only (a payment already in progress is still processed). */
    public function void(Request $request, string $id, Events $events): JsonResponse
    {
        return $this->idempotent($request, function () use ($request, $id, $events) {
            $i = $this->invoice($request, $id);
            if (! $i) {
                return $this->missing($id);
            }
            if (! in_array($i->status(), ['sent', 'overdue', 'paying'], true)) {
                return ApiError::make('invoice_not_open', '無効化できるのは確定済み・未払いの請求書だけです（下書きは削除してください）。', 422);
            }
            $i->update(['voided_at' => now()]);
            AuditLog::record('merchant_invoice.voided', $request->attributes->get('api_key'), $i);
            $events->invoice($i, 'invoice.voided');

            return response()->json(InvoicePresenter::present($i->fresh()));
        });
    }

    private function issueNow(Request $request, MerchantInvoices $invoices, MerchantInvoice $i, bool $send): MerchantInvoice
    {
        $i = $invoices->issue($i, $send);
        AuditLog::record('merchant_invoice.issued', $request->attributes->get('api_key'), $i, null, ['number' => $i->number, 'total_jpy' => $i->total_jpy]);

        return $i->fresh();
    }

    /** Same conditions as the portal: due date not past; live: online contract and a wallet. */
    private function finalizeError(Request $request, MerchantInvoice $i): ?JsonResponse
    {
        if ($i->due_on->lt(today())) {
            return ApiError::make('invoice_past_due', '支払期限が過ぎています。due_date を直してから確定してください。', 422);
        }
        $m = $this->merchant($request);
        if (! $this->livemode($request)) {
            return null;
        }
        if (! $m->usesOnline()) {
            return ApiError::make('online_not_enabled', 'オンライン決済のご利用がない契約です。', 403);
        }
        if ($m->liveBlocked()) {
            return ApiError::make('initial_fee_unpaid', OnlineFees::API_MESSAGE, 403);
        }
        $payable = Currency::where('enabled', true)->whereIn('code', $m->enabled_currencies ?? [])->pluck('code')
            ->filter(fn ($c) => MerchantWallet::activeFor($m->id, $c) !== null);

        return $payable->isEmpty() ? ApiError::make('wallet_not_registered', '受取ウォレットが登録されていないため、請求書を確定できません。', 400) : null;
    }

    /** @return array<string, mixed>|JsonResponse  MerchantInvoices::save() input, plus 'send' */
    private function validated(Request $request, bool $creating, ?MerchantInvoice $current = null): array|JsonResponse
    {
        $in = $request->json()->all();
        $req = $creating ? 'required' : 'sometimes';
        $v = Validator::make($in, [
            'customer' => [$req, 'array'],
            'customer.name' => [$creating ? 'required' : 'required_with:customer', 'string', 'max:100'],
            'customer.email' => [$creating ? 'required' : 'required_with:customer', 'email:rfc', 'max:254'],
            'customer.honorific' => ['nullable', Rule::in(MerchantInvoice::HONORIFICS)],
            'customer.contact' => ['nullable', 'string', 'max:60'],
            'customer.address' => ['nullable', 'string', 'max:200'],
            'customer.locale' => ['nullable', Rule::in(['ja', 'en'])],
            'title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'lines' => [$req, 'array', 'min:1', 'max:'.MerchantInvoice::MAX_LINES],
            'lines.*.description' => ['required', 'string', 'max:100'],
            'lines.*.quantity' => ['required', 'integer', new NotBoolean, 'min:1', 'max:99999'],
            'lines.*.unit_amount_jpy' => ['required', 'integer', new NotBoolean, 'min:0', 'max:'.PaymentService::MAX_AMOUNT_JPY],
            'lines.*.tax_rate' => ['required', Rule::in(array_keys(MerchantInvoice::TAX_RATES))],
            'prices_include_tax' => ['sometimes', 'boolean'],
            'due_date' => ['bail', $req, 'string', 'date_format:Y-m-d', 'after_or_equal:today'],
            'issued_on' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
            'registration_number' => ['sometimes', 'nullable', 'regex:/^T\d{13}$/'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'metadata' => ['sometimes', 'nullable', 'array', 'max:50'], 'metadata.*' => ['nullable', 'string', 'max:500'],
            'send' => ['sometimes', 'boolean'],
        ], ['registration_number.regex' => 'registration_number は「T」と13桁の数字にしてください。', 'due_date.after_or_equal' => 'due_date は今日以降の日付にしてください。']);
        if ($v->fails()) {
            return ApiError::validation($v);
        }
        $d = $v->validated();
        if ($error = $this->metadataError($d['metadata'] ?? null)) {
            return $error;
        }
        $c = $d['customer'] ?? null;
        $lines = isset($d['lines']) ? array_map(fn ($l) => [
            'description' => $l['description'], 'quantity' => (int) $l['quantity'], 'unit_price' => (int) $l['unit_amount_jpy'], 'tax_rate' => (string) $l['tax_rate'],
        ], $d['lines']) : $current->lines;
        $mode = array_key_exists('prices_include_tax', $d) ? ($d['prices_include_tax'] ? 'incl' : 'excl') : ($current->price_mode ?? 'excl');
        $total = MerchantInvoice::totals($lines, $mode)['total_jpy'];
        if ($total < 1 || $total > PaymentService::MAX_AMOUNT_JPY) {
            return ApiError::make('parameter_invalid', '合計金額は1円以上、'.number_format(PaymentService::MAX_AMOUNT_JPY).'円以下にしてください。', 400, 'lines');
        }
        $keep = fn (string $k, string $column, mixed $default = null) => array_key_exists($k, $d) ? $d[$k] : ($current ? $current->{$column} : $default);

        return [
            'customer_name' => $c['name'] ?? $current->customer_name,
            'honorific' => $c ? ($c['honorific'] ?? '御中') : $current->honorific,
            'customer_contact' => $c ? ($c['contact'] ?? null) : $current->customer_contact,
            'customer_email' => $c['email'] ?? $current->customer_email,
            'customer_address' => $c ? ($c['address'] ?? null) : $current->customer_address,
            'locale' => $c ? ($c['locale'] ?? 'ja') : ($current->locale ?: 'ja'),
            'title' => $keep('title', 'title') ?? '請求書',
            'issued_on' => $keep('issued_on', 'issued_on'),
            'due_on' => $keep('due_date', 'due_on'),
            'registration_number' => $keep('registration_number', 'registration_number'),
            'notes' => $keep('notes', 'notes'),
            'price_mode' => $mode, 'lines' => $lines,
            'send' => (bool) ($d['send'] ?? false),
        ] + (array_key_exists('metadata', $d) ? ['metadata' => $d['metadata']] : []);
    }

    private function invoices(Request $request)
    {
        return MerchantInvoice::anyMode()->where('merchant_id', $this->merchant($request)->id)->where('livemode', $this->livemode($request));
    }

    private function invoice(Request $request, string $id): ?MerchantInvoice
    {
        return ExactId::check($this->invoices($request)->where('public_id', $id)->first(), $id);
    }

    private function missing(string $id): JsonResponse
    {
        return ApiError::make('resource_missing', "請求書 {$id} は見つかりません。", 404, 'id');
    }
}
