<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ListsPayments;
use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\Terminal;
use App\Services\Payments\PaymentMonitor;
use App\Support\Input;
use App\Support\Portal;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** 取引管理 (admin): every merchant's payments; manual completion with a reason, internal memo, CSV. */
class PaymentController extends Controller
{
    use ListsPayments;

    public function index(Request $request): View
    {
        [$q, $f] = $this->query($request);
        [$tabs, $payments] = $this->listing($q, $f);

        return view('payments.index', ['portal' => Portal::Admin, 'tabs' => $tabs, 'payments' => $payments, 'f' => $f,
            'merchants' => Merchant::whereIn('id', $payments->pluck('merchant_id'))->get()->keyBy('id'),
            'terminals' => Terminal::whereIn('id', $payments->pluck('terminal_id')->filter())->pluck('device_no', 'id')]);
    }

    public function csv(Request $request): StreamedResponse
    {
        [$q, $f] = $this->query($request);
        AuditLog::record('payments.exported', $request->user('admin'), null, null, array_filter($f));

        return $this->csvDownload($q, $f, true, 'payments');
    }

    /** The admin list adds the merchant and agent filters to the shared ones. */
    private function query(Request $request): array
    {
        $q = Payment::query();
        $f = $this->filtered($request, $q);
        $f['merchant'] = Input::partnerCode((string) $request->query('merchant')) ?: null;
        $f['agent'] = Input::partnerCode((string) $request->query('agent')) ?: null;
        if ($f['merchant']) {
            $q->whereIn('merchant_id', Merchant::where('code', $f['merchant'])->select('id'));
        }
        if ($f['agent']) {
            $q->whereIn('merchant_id', Merchant::whereIn('agent_id', Agent::where('code', $f['agent'])->select('id'))->select('id'));
        }

        return [$q, $f];
    }

    public function complete(Request $request, Payment $payment, PaymentMonitor $monitor): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '手動で完了にする理由']);
        $before = $payment->status;
        try {
            DB::transaction(fn () => $monitor->completeManually(Payment::lockForUpdate()->findOrFail($payment->id)));
        } catch (\DomainException $e) {
            return back()->withErrors(['complete' => $e->getMessage()]);
        }
        AuditLog::record('payment.completed_manually', $request->user('admin'), $payment, ['status' => $before], ['status' => $payment->fresh()->status], $data['reason']);

        return back()->with('status', '決済を手動で完了にしました（理由を操作ログに記録しました）。');
    }

    public function memo(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['memo' => ['nullable', 'string', 'max:2000']], [], ['memo' => 'メモ']);
        $payment->forceFill(['admin_memo' => $data['memo'] ?? null])->save();
        AuditLog::record('payment.memo', $request->user('admin'), $payment);

        return back()->with('status', 'メモを保存しました。');
    }

    public function show(Request $request, Payment $payment): View
    {
        return view('payments.show', ['portal' => Portal::Admin, 'p' => $payment, 'merchant' => $payment->merchant,
            'canComplete' => $request->user('admin')->hasRole('super', 'admin') && in_array($payment->status, PaymentMonitor::MANUAL_COMPLETABLE, true)
                && BigDecimal::of($payment->received_amount ?: '0')->isPositive(),
            'opLogs' => AuditLog::where('subject_type', 'Payment')->where('subject_id', $payment->id)->orderBy('id')->get(),
            'admins' => AdminUser::pluck('name', 'id'),
            'terminal' => $payment->terminal_id ? Terminal::find($payment->terminal_id) : null]);
    }
}
