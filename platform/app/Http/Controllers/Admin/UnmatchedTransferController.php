<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentAlert;
use App\Models\UnmatchedTransfer;
use App\Services\Payments\PaymentMonitor;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 未照合の入金: transfers into merchants' receiving addresses that no payment claimed.
 * The operator assigns one to the payment it was meant for, or marks it as not a payment.
 */
class UnmatchedTransferController extends Controller
{
    public function index(Request $request): View
    {
        $status = array_key_exists((string) $request->query('status'), UnmatchedTransfer::STATUS) ? $request->query('status') : 'open';

        return view('admin.unmatched.index', [
            'status' => $status,
            'counts' => UnmatchedTransfer::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'rows' => UnmatchedTransfer::with(['merchant', 'payment'])->where('status', $status)->latest('occurred_at')->simplePaginate(50)->withQueryString(),
            'canAct' => $request->user('admin')->hasRole('super', 'admin'),
        ]);
    }

    /** The transfer becomes a transaction of the chosen payment, which then moves on (or is completed by hand). */
    public function assign(Request $request, UnmatchedTransfer $transfer, PaymentMonitor $monitor): RedirectResponse
    {
        abort_unless($transfer->status === 'open', 409);
        $data = $request->validate(['payment' => ['required', 'string', 'max:32'], 'note' => ['required', 'string', 'max:255']], [],
            ['payment' => '決済ID', 'note' => '割り当ての理由']);
        $payment = Payment::where('public_id', trim($data['payment']))->first();
        if (! $payment || $payment->merchant_id !== $transfer->merchant_id || $payment->currency !== $transfer->currency) {
            throw ValidationException::withMessages(['payment' => '同じ加盟店・同じ通貨の決済IDを入力してください。']);
        }
        if (! in_array($payment->status, ['awaiting_payment', 'detected', 'underpaid', 'expired', 'failed', 'canceled'], true)) {
            throw ValidationException::withMessages(['payment' => 'この決済はすでに完了または取消済みのため、割り当てられません。']);
        }
        $payment = DB::transaction(function () use ($transfer, $payment, $data, $request, $monitor) {
            // Two operators may submit at the same moment: re-check both rows under lock.
            $transfer = UnmatchedTransfer::lockForUpdate()->findOrFail($transfer->id);
            abort_unless($transfer->status === 'open', 409);
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            abort_unless(in_array($payment->status, ['awaiting_payment', 'detected', 'underpaid', 'expired', 'failed', 'canceled'], true), 409);
            $payment->transactions()->create(['tx_hash' => $transfer->tx_hash, 'amount' => $transfer->amount, 'from_address' => $transfer->from_address,
                'confirmations' => $payment->required_confirmations, 'detected_at' => $transfer->occurred_at, 'status' => 'confirmed']);
            $transfer->update(['status' => 'assigned', 'payment_id' => $payment->id, 'resolved_by' => $request->user('admin')->id,
                'note' => $data['note'], 'resolved_at' => now()]);
            AuditLog::record('unmatched.assigned', $request->user('admin'), $payment, null, ['tx_hash' => $transfer->tx_hash], $data['note']);
            if (in_array($payment->status, PaymentMonitor::MONITORED, true)) {
                return $monitor->settle($payment, 'admin');
            }
            // Expired / failed / canceled: the amount is recorded; the operator completes it on the payment page.
            $received = $payment->transactions()->where('status', '!=', 'dropped')->get()->reduce(fn ($s, $t) => $s->plus($t->amount), BigDecimal::zero());
            $payment->forceFill(['received_amount' => (string) $received])->save();

            return $payment;
        });
        $this->resolveAlert($transfer);

        return redirect()->route('admin.payments.show', $payment)->with('status', in_array($payment->status, ['confirmed', 'overpaid'], true)
            ? '入金を割り当て、決済を完了にしました。' : '入金を割り当てました。内容を確認し、必要なら「手動で完了にする」を押してください。');
    }

    public function dismiss(Request $request, UnmatchedTransfer $transfer): RedirectResponse
    {
        abort_unless($transfer->status === 'open', 409);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        // Conditional update: of two simultaneous submits only one can move it out of 'open'.
        $updated = UnmatchedTransfer::whereKey($transfer->id)->where('status', 'open')
            ->update(['status' => 'dismissed', 'resolved_by' => $request->user('admin')->id, 'note' => $data['reason'], 'resolved_at' => now()]);
        abort_unless($updated === 1, 409);
        $transfer->refresh();
        AuditLog::record('unmatched.dismissed', $request->user('admin'), $transfer->merchant, null, ['tx_hash' => $transfer->tx_hash], $data['reason']);
        $this->resolveAlert($transfer);

        return back()->with('status', '対象外にしました。');
    }

    /** The merchant's alert for this currency closes once nothing is left open. */
    private function resolveAlert(UnmatchedTransfer $transfer): void
    {
        if (UnmatchedTransfer::where('merchant_id', $transfer->merchant_id)->where('currency', $transfer->currency)->where('status', 'open')->doesntExist()) {
            PaymentAlert::open()->where('type', 'unmatched')->where('merchant_id', $transfer->merchant_id)->where('currency', $transfer->currency)
                ->update(['status' => 'resolved', 'resolved_at' => now(), 'resolution' => '未照合の入金をすべて対応済み']);
        }
    }
}
