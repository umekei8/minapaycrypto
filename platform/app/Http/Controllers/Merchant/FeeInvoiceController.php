<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\FeeInvoice;
use App\Models\MerchantInitialFee;
use App\Models\MonthClose;
use App\Models\Payment;
use App\Services\Billing\FeeBilling;
use App\Support\Csv;
use App\Support\PaymentView;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FeeInvoiceController extends Controller
{
    public function index(Request $request, FeeBilling $billing): View
    {
        $merchant = $request->user('merchant')->merchant;

        return view('merchant.fee-invoices.index', [
            'portal' => Portal::Merchant, 'merchant' => $merchant, 'est' => $billing->estimate($merchant),
            'invoices' => FeeInvoice::where('merchant_id', $merchant->id)->where('status', '!=', 'void')->orderByDesc('period')->get(),
            'initialFees' => MerchantInitialFee::where('merchant_id', $merchant->id)->where('status', '!=', 'void')->orderByDesc('id')->get(),
        ]);
    }

    /** オンライン初期費用の請求書 (Merchants\OnlineFees). */
    public function initialFee(Request $request, MerchantInitialFee $fee): View
    {
        abort_unless((int) $fee->merchant_id === (int) $request->user('merchant')->merchant_id && $fee->status !== 'void', 404);

        return view('merchant.initial-fee', ['portal' => Portal::Merchant, 'f' => $fee->load('merchant')]);
    }

    public function show(Request $request, FeeInvoice $invoice): View
    {
        $this->own($request, $invoice);

        return view('merchant.fee-invoices.show', ['portal' => Portal::Merchant, 'inv' => $invoice]);
    }

    /** The payments behind an invoice, one row each (UTF-8 with BOM for spreadsheet software). */
    public function csv(Request $request, FeeInvoice $invoice): StreamedResponse
    {
        $this->own($request, $invoice);
        [$from, $to] = MonthClose::range($invoice->period);

        return response()->streamDownload(function () use ($invoice, $from, $to) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            Csv::put($out, ['完了日時', '決済ID', 'チャネル', '通貨', '請求額（円）', '受取数量', '利用料率（税抜）', '利用料（暗号資産建て・税抜）', '状態']);
            Payment::where('merchant_id', $invoice->merchant_id)->whereIn('status', ['confirmed', 'overpaid'])
                ->where('confirmed_at', '>=', $from)->where('confirmed_at', '<', $to)->orderBy('confirmed_at')
                ->each(function (Payment $p) use ($out) {
                    Csv::put($out, [$p->confirmed_at->format('Y-m-d H:i:s'), $p->public_id, PaymentView::CHANNEL[$p->channel] ?? $p->channel, $p->currency,
                        $p->total_jpy, PaymentView::amount($p->received_amount, $p->currency), rtrim(rtrim((string) $p->fee_rate, '0'), '.'),
                        rtrim(rtrim((string) $p->fee_crypto, '0'), '.'), PaymentView::STATUS[$p->status][0] ?? $p->status]);
                });
            fclose($out);
        }, $invoice->number.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function own(Request $request, FeeInvoice $invoice): void
    {
        abort_unless((int) $invoice->merchant_id === (int) $request->user('merchant')->merchant_id && $invoice->status !== 'void', 404);
    }
}
