<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Wallets\AddressValidator;
use App\Services\Webhooks\Events;
use App\Support\Portal;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 返金管理. The merchant refunds the customer by itself (cash, bank, its own wallet) and
 * records it here; the payment keeps its status and gets a refund status. Records are
 * never deleted: corrections are edits (logged) or cancellations with a reason.
 */
class RefundController extends Controller
{
    /** Payments that received money and can have refunds recorded. */
    public const REFUNDABLE = ['confirmed', 'overpaid', 'underpaid', 'expired'];

    private const LABELS = ['scope' => '返金の範囲', 'amount_jpy' => '返金額（円）', 'reason' => '理由', 'method' => '返金方法',
        'currency' => '返金した通貨', 'crypto_amount' => '返金した数量', 'to_address' => '返金先アドレス', 'tx_hash' => '返金のトランザクションID',
        'status' => '状態', 'memo' => 'メモ', 'refunded_at' => '返金日'];

    public function index(Request $request): View
    {
        $merchantId = $request->user('merchant')->merchant_id;
        $status = array_key_exists((string) $request->query('status'), Refund::STATUS) ? $request->query('status') : null;

        return view('refunds.index', [
            'portal' => Portal::Merchant, 'status' => $status,
            'refunds' => Refund::with('payment')->where('merchant_id', $merchantId)->when($status, fn ($q) => $q->where('status', $status))
                ->latest('id')->simplePaginate(50)->withQueryString(),
            'counts' => Refund::where('merchant_id', $merchantId)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function create(Request $request, Payment $payment): View
    {
        $this->ensureRefundable($request, $payment);

        $others = $this->others($payment);
        $left = $payment->total_jpy - (int) $others->where('status', '!=', 'canceled')->sum('amount_jpy');

        return view('merchant.refunds.form', ['p' => $payment, 'r' => new Refund([
            'scope' => $left < $payment->total_jpy ? 'partial' : 'full', 'amount_jpy' => max($left, 0) ?: null, 'method' => 'crypto_same', 'currency' => $payment->currency,
            'status' => 'done', 'reason' => $payment->status === 'overpaid' ? 'overpaid' : ($payment->status === 'expired' ? 'late' : 'customer'),
            'to_address' => $payment->transactions()->orderBy('id')->value('from_address'),
        ]), 'others' => $others]);
    }

    public function store(Request $request, Payment $payment, AddressValidator $validator): RedirectResponse
    {
        $this->ensureRefundable($request, $payment);
        $data = $this->validated($request, $validator);
        $user = $request->user('merchant');
        $refund = DB::transaction(function () use ($data, $payment, $user) {
            $refund = Refund::create($data + ['public_id' => Refund::nextId(), 'payment_id' => $payment->id,
                'merchant_id' => $payment->merchant_id, 'created_by' => $user->id]);
            Refund::syncPaymentStatus($payment);
            AuditLog::record('refund.created', $user, $refund, null, ['status' => $refund->status, 'amount_jpy' => $refund->amount_jpy]);
            app(Events::class)->refund($refund, 'refund.created');

            return $refund;
        });

        return redirect()->route('merchant.refunds.show', $refund)->with('status', '返金を記録しました（'.$refund->public_id.'）。');
    }

    public function show(Request $request, Refund $refund): View
    {
        $this->own($request, $refund);

        return view('refunds.show', ['portal' => Portal::Merchant, 'r' => $refund, 'logs' => $this->logs($refund)]);
    }

    public function edit(Request $request, Refund $refund): View
    {
        $this->own($request, $refund);
        $this->ownerOnly($request);
        abort_if($refund->status === 'canceled', 409);

        return view('merchant.refunds.form', ['p' => $refund->payment, 'r' => $refund, 'others' => $this->others($refund->payment, $refund)]);
    }

    public function update(Request $request, Refund $refund, AddressValidator $validator): RedirectResponse
    {
        $this->own($request, $refund);
        $this->ownerOnly($request);
        abort_if($refund->status === 'canceled', 409);
        $data = $this->validated($request, $validator);
        DB::transaction(function () use ($refund, $data, $request) {
            $before = $refund->only(array_keys($data));
            $refund->update($data);
            $after = $refund->fresh()->only(array_keys($data));
            $changed = array_keys(array_filter($after, fn ($v, $k) => (string) $v !== (string) $before[$k], ARRAY_FILTER_USE_BOTH));
            if ($changed) {
                AuditLog::record('refund.updated', $request->user('merchant'), $refund,
                    array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)));
                app(Events::class)->refund($refund->fresh(), 'refund.updated');
            }
            Refund::syncPaymentStatus($refund->payment);
        });

        return redirect()->route('merchant.refunds.show', $refund)->with('status', '返金の記録を更新しました。');
    }

    public function cancel(Request $request, Refund $refund): RedirectResponse
    {
        $this->own($request, $refund);
        $this->ownerOnly($request);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '取消の理由']);
        abort_if($refund->status === 'canceled', 409);
        DB::transaction(function () use ($refund, $data, $request) {
            $before = $refund->status;
            $refund->update(['status' => 'canceled', 'cancel_reason' => $data['reason']]);
            AuditLog::record('refund.canceled', $request->user('merchant'), $refund, ['status' => $before], ['status' => 'canceled'], $data['reason']);
            app(Events::class)->refund($refund, 'refund.canceled');
            Refund::syncPaymentStatus($refund->payment);
        });

        return back()->with('status', '返金の記録を取り消しました（記録は「取消済」として残ります）。');
    }

    private function validated(Request $request, AddressValidator $validator): array
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(['full', 'partial'])],
            'amount_jpy' => ['required', 'integer', 'min:1', 'max:10000000'],
            'reason' => ['required', Rule::in(array_keys(Refund::REASONS))],
            'method' => ['required', Rule::in(array_keys(Refund::METHODS))],
            'currency' => ['nullable', 'required_if:method,crypto_same,crypto_other', Rule::in(['BTC', 'ETH', 'SOL', 'XRP', 'JPYC'])],
            'crypto_amount' => ['nullable', 'required_if:method,crypto_same,crypto_other', 'numeric', 'gt:0', 'max:1000000000'],
            'to_address' => ['nullable', 'string', 'max:128'],
            'tx_hash' => ['nullable', 'string', 'max:128', 'regex:/^[0-9A-Za-z]+$/'],
            'status' => ['required', Rule::in(['pending', 'done'])],
            'refunded_at' => ['nullable', 'date', 'before_or_equal:today'],
            'memo' => ['nullable', 'string', 'max:2000'],
        ], ['tx_hash.regex' => '英数字だけで入力してください（0x は付けたままで構いません）。'], self::LABELS);

        $crypto = in_array($data['method'], ['crypto_same', 'crypto_other'], true);
        if ($crypto && ! empty($data['to_address']) && ($error = $validator->error($data['currency'], trim($data['to_address'])))) {
            throw ValidationException::withMessages(['to_address' => $error]);
        }
        if (! $crypto) {
            $data['currency'] = $data['crypto_amount'] = $data['to_address'] = $data['tx_hash'] = null;
        } else {
            $data['crypto_amount'] = (string) BigDecimal::of($data['crypto_amount']);
            $data['to_address'] = isset($data['to_address']) ? trim($data['to_address']) : null;
        }
        $data['refunded_at'] = $data['status'] === 'done' ? ($data['refunded_at'] ?? now()->toDateString()) : null;

        return $data;
    }

    private function ensureRefundable(Request $request, Payment $payment): void
    {
        $this->ownerOnly($request);
        abort_unless((int) $payment->merchant_id === (int) $request->user('merchant')->merchant_id, 404);
        abort_unless(in_array($payment->status, self::REFUNDABLE, true) && BigDecimal::of($payment->received_amount)->isPositive(), 409,
            '送金を受け取った決済だけ、返金を記録できます。');
    }

    private function ownerOnly(Request $request): void
    {
        abort_unless($request->user('merchant')->role === 'owner', 403, '返金の記録は、オーナー権限のユーザーだけが行えます。');
    }

    private function own(Request $request, Refund $refund): void
    {
        abort_unless((int) $refund->merchant_id === (int) $request->user('merchant')->merchant_id, 404);
    }

    private function others(Payment $payment, ?Refund $except = null)
    {
        return Refund::where('payment_id', $payment->id)->when($except, fn ($q) => $q->where('id', '!=', $except->id))->orderBy('id')->get();
    }

    public static function logs(Refund $refund)
    {
        return AuditLog::where('subject_type', 'Refund')->where('subject_id', $refund->id)->orderBy('id')->get();
    }
}
