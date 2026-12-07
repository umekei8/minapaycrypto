<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ListsPayments;
use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\Terminal;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** 取引管理 (admin): every merchant's payments, read-only for now. */
class PaymentController extends Controller
{
    use ListsPayments;

    public function index(Request $request): View
    {
        $q = Payment::query();
        $f = $this->filtered($request, $q);
        $f['merchant'] = strtoupper(trim((string) $request->query('merchant'))) ?: null;
        if ($f['merchant']) {
            $q->whereIn('merchant_id', Merchant::where('code', $f['merchant'])->select('id'));
        }
        [$tabs, $payments] = $this->listing($q, $f);

        return view('payments.index', ['portal' => Portal::Admin, 'tabs' => $tabs, 'payments' => $payments, 'f' => $f,
            'merchants' => Merchant::whereIn('id', $payments->pluck('merchant_id'))->get()->keyBy('id'),
            'terminals' => Terminal::whereIn('id', $payments->pluck('terminal_id')->filter())->pluck('device_no', 'id')]);
    }

    public function show(Payment $payment): View
    {
        return view('payments.show', ['portal' => Portal::Admin, 'p' => $payment, 'merchant' => $payment->merchant,
            'terminal' => $payment->terminal_id ? Terminal::find($payment->terminal_id) : null]);
    }
}
