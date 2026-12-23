<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantInitialFee;
use App\Services\Banking\Receivables;
use App\Services\Merchants\OnlineFees;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * オンライン初期費用の請求書 (Merchants\OnlineFees): issue (when it was not issued on approval), show, record the
 * payment, void, resend; on the merchant, waive the fee (lift the live block) and set the months of the online fees.
 */
class InitialFeeController extends Controller
{
    public function issue(Request $request, Merchant $merchant, OnlineFees $fees): RedirectResponse
    {
        if ($blockers = $fees->blockers($merchant)) {
            return back()->with('error', implode(' ', $blockers));
        }
        $fee = $fees->issue($merchant, $request->user('admin'));
        // A new invoice (e.g. after voiding one) puts the merchant back on hold until it is paid.
        $fees->setBlocked($merchant, true, $request->user('admin'), 'オンライン初期費用の請求書を発行（'.$fee->number.'）');

        return redirect()->route('admin.initial-fees.show', $fee)->with('status', 'オンライン初期費用の請求書を発行し、加盟店にメールで通知しました。');
    }

    public function show(Request $request, MerchantInitialFee $fee): View
    {
        return view('admin.initial-fees.show', ['portal' => Portal::Admin, 'f' => $fee->load('merchant'),
            'logs' => AuditLog::where('subject_type', 'MerchantInitialFee')->where('subject_id', $fee->id)->orderBy('id')->get(),
            'canAct' => $request->user('admin')->hasRole('super', 'admin', 'accounting')]);
    }

    public function paid(Request $request, MerchantInitialFee $fee): RedirectResponse
    {
        if ($fee->status !== 'unpaid') {
            return back()->with('error', OnlineFees::STALE);
        }
        $data = $request->validate(['paid_on' => ['required', 'date', 'before_or_equal:today'], 'payment_note' => ['nullable', 'string', 'max:255']],
            ['paid_on.before_or_equal' => ':attributeは今日以前の日付にしてください。'], ['paid_on' => '入金日', 'payment_note' => 'メモ']);
        if (! app(Receivables::class)->pay('online', $fee, $data['paid_on'], $data['payment_note'] ?? null, $request->user('admin'))) {
            return back()->with('error', OnlineFees::STALE);
        }

        return back()->with('status', '入金済みにしました。加盟店は本番の決済を利用できるようになり、メールでお知らせしました。');
    }

    public function unpaid(Request $request, MerchantInitialFee $fee): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '理由']);
        try {
            $deposits = app(Receivables::class)->unpay('online', $fee, $data['reason'], $request->user('admin'));
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', '未入金に戻しました。加盟店の本番の決済は、入金を確認するまで止まります。'.($deposits ? '紐付いていた入金は入金消込で「未照合」に戻しました。' : ''));
    }

    public function void(Request $request, MerchantInitialFee $fee, OnlineFees $fees): RedirectResponse
    {
        if ($fee->status !== 'unpaid') {
            return back()->with('error', OnlineFees::STALE);
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '取消の理由']);
        if (! $fees->void($fee, $data['reason'], $request->user('admin'))) {
            return back()->with('error', OnlineFees::STALE);
        }

        return back()->with('status', '請求書を取り消しました。加盟店の本番の決済は止まったままです（新しい請求書の発行、または加盟店詳細で初期費用の免除ができます）。');
    }

    public function resend(Request $request, MerchantInitialFee $fee, OnlineFees $fees): RedirectResponse
    {
        abort_unless($fee->status === 'unpaid', 409);
        $ok = $fees->mail($fee);
        AuditLog::record('merchant_initial_fee.resent', $request->user('admin'), $fee);

        return back()->with($ok ? 'status' : 'error', $ok ? '加盟店にメールを再送しました。' : 'メールを送信できませんでした。');
    }

    /** 免除: live payments start without the initial fee being paid (an unpaid invoice should be voided as well). */
    public function waive(Request $request, Merchant $merchant, OnlineFees $fees): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => '免除の理由']);
        if (MerchantInitialFee::where('merchant_id', $merchant->id)->where('status', 'unpaid')->exists()) {
            return back()->with('error', '未入金の請求書があります。先に請求書を取り消してから免除してください。');
        }
        if (! $fees->setBlocked($merchant, false, $request->user('admin'), 'オンライン初期費用の免除：'.$data['reason'])) {
            return back()->with('error', OnlineFees::STALE);
        }

        return back()->with('status', 'オンライン初期費用を免除し、本番の決済を利用できるようにしました。');
    }

    /** The months the online-only monthly fee is charged (empty "from" = no online fees). */
    public function months(Request $request, Merchant $merchant): RedirectResponse
    {
        $data = $request->validate([
            'online_fees_from' => ['nullable', 'date_format:Y-m'],
            'online_fees_until' => ['nullable', 'date_format:Y-m'],
            'reason' => ['required', 'string', 'max:255'],
        ], [], ['online_fees_from' => '月額費用の開始月', 'online_fees_until' => '月額費用の最終月', 'reason' => '理由']);
        $from = isset($data['online_fees_from']) ? Carbon::parse($data['online_fees_from'].'-01') : null;
        $until = isset($data['online_fees_until']) ? Carbon::parse($data['online_fees_until'].'-01')->endOfMonth()->startOfDay() : null;
        // The same month as stored keeps its day (e.g. the approval date).
        if ($from && $merchant->online_fees_from?->format('Y-m') === $from->format('Y-m')) {
            $from = $merchant->online_fees_from->copy();
        }
        if ($until && $merchant->online_fees_until?->format('Y-m') === $until->format('Y-m')) {
            $until = $merchant->online_fees_until->copy();
        }
        if ($until && ! $from) {
            return back()->withErrors(['online_fees_until' => '最終月は、開始月と一緒に指定してください。']);
        }
        if ($from && $until && $until->lt($from)) {
            return back()->withErrors(['online_fees_until' => '最終月は開始月以降にしてください。']);
        }
        $before = ['online_fees_from' => $merchant->online_fees_from?->toDateString(), 'online_fees_until' => $merchant->online_fees_until?->toDateString()];
        $after = ['online_fees_from' => $from?->toDateString(), 'online_fees_until' => $until?->toDateString()];
        if ($before === $after) {
            return back()->with('status', '変更はありませんでした。');
        }
        $merchant->update($after);
        AuditLog::record('merchant.online_fees_updated', $request->user('admin'), $merchant, $before, $after, $data['reason']);

        return back()->with('status', $from ? 'オンライン月額費用を '.$from->format('Y年n月').'分から'.($until ? $until->format('Y年n月').'分まで' : '').'請求するように設定しました（月末の締めで請求書に含めます）。'
            : 'オンライン月額費用を請求しない設定にしました。');
    }
}
