<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Concerns\ListsPayments;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentAlert;
use App\Models\Terminal;
use App\Models\UnmatchedTransfer;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentService;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** 取引管理 (merchant): this merchant's payments only. */
class PaymentController extends Controller
{
    use ListsPayments;

    public function index(Request $request): View
    {
        $q = Payment::where('merchant_id', $request->user('merchant')->merchant_id);
        $f = $this->filtered($request, $q);
        [$tabs, $payments] = $this->listing($q, $f);

        return view('payments.index', ['portal' => Portal::Merchant, 'tabs' => $tabs, 'payments' => $payments, 'f' => $f,
            'terminals' => Terminal::whereIn('id', $payments->pluck('terminal_id')->filter())->pluck('device_no', 'id')]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $q = Payment::where('merchant_id', $request->user('merchant')->merchant_id);

        return $this->csvDownload($q, $this->filtered($request, $q), false, 'payments');
    }

    public function memo(Request $request, Payment $payment): RedirectResponse
    {
        abort_unless((int) $payment->merchant_id === (int) $request->user('merchant')->merchant_id, 404);
        $data = $request->validate(['memo' => ['nullable', 'string', 'max:2000']], [], ['memo' => 'メモ']);
        $payment->forceFill(['merchant_memo' => $data['memo'] ?? null])->save();

        return back()->with('status', 'メモを保存しました。');
    }

    public function show(Request $request, Payment $payment): View
    {
        abort_unless((int) $payment->merchant_id === (int) $request->user('merchant')->merchant_id, 404);

        return view('payments.show', ['portal' => Portal::Merchant, 'p' => $payment,
            'terminal' => $payment->terminal_id ? Terminal::find($payment->terminal_id) : null]);
    }

    public function cancel(Request $request, Payment $payment, PaymentService $service): RedirectResponse
    {
        abort_unless((int) $payment->merchant_id === (int) $request->user('merchant')->merchant_id, 404);
        try {
            $service->cancel($payment, 'merchant');
        } catch (PaymentException $e) {
            return back()->withErrors(['cancel' => $e->getMessage()]);
        }

        return back()->with('status', '決済を取り消しました。');
    }

    /** 未照合の入金: transfers to the merchant's addresses that no payment claimed (the operator handles them). */
    /** 確認済みにする: the merchant's own alerts leave its dashboard (the operator's alert stays open). */
    public function ackAlerts(Request $request): RedirectResponse
    {
        $user = $request->user('merchant');
        $ids = array_map('intval', (array) $request->input('ids', []));
        $n = PaymentAlert::where('merchant_id', $user->merchant_id)->forMerchants()->whereIn('id', $ids)->whereNull('merchant_ack_at')
            ->update(['merchant_ack_at' => now(), 'merchant_ack_by' => $user->id]);
        if ($n) {
            AuditLog::record('payment_alert.acknowledged', $user, $user->merchant, null, ['alerts' => $ids]);
        }

        return back()->with('status', $n ? "{$n}件のアラートを確認済みにしました。" : '確認済みにするアラートはありません。');
    }

    public function unmatched(Request $request): View
    {
        return view('merchant.unmatched.index', [
            'rows' => UnmatchedTransfer::with('payment')->where('merchant_id', $request->user('merchant')->merchant_id)
                ->latest('occurred_at')->limit(100)->get(),
        ]);
    }
}
