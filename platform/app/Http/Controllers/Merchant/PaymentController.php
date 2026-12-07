<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Concerns\ListsPayments;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Terminal;
use App\Services\Payments\PaymentException;
use App\Services\Payments\PaymentService;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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
}
