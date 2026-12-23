<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Merchant;
use App\Models\Payment;
use App\Models\Refund;
use App\Support\Csv;
use App\Support\Input;
use App\Support\PaymentView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** 返金記録の一覧（Admin・加盟店）: filters, this month's figures and the CSV. */
trait ListsRefunds
{
    /** @return array{status:?string, method:?string, currency:?string, from:?string, to:?string, merchant:?string} */
    private function refundFilters(Request $request, bool $admin): array
    {
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;

        return [
            'status' => array_key_exists((string) $request->query('status'), Refund::STATUS) ? $request->query('status') : null,
            'method' => array_key_exists((string) $request->query('method'), Refund::METHODS) ? $request->query('method') : null,
            'currency' => in_array($request->query('currency'), PaymentView::COINS, true) ? $request->query('currency') : null,
            'from' => $date($request->query('from')), 'to' => $date($request->query('to')),
            'merchant' => $admin ? (Input::partnerCode((string) $request->query('merchant')) ?: null) : null,
        ];
    }

    /** Everything but the status: the status tabs count within the other filters. */
    private function refundBase(array $f, ?int $merchantId): Builder
    {
        return Refund::query()
            ->when($merchantId, fn ($q) => $q->where('merchant_id', $merchantId))
            ->when($f['merchant'], fn ($q, $code) => $q->whereIn('merchant_id', Merchant::where('code', $code)->select('id')))
            ->when($f['method'], fn ($q, $m) => $q->where('method', $m))
            ->when($f['currency'], fn ($q, $c) => $q->where('currency', $c))
            ->when($f['from'], fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($f['to'], fn ($q, $d) => $q->where('created_at', '<', Carbon::parse($d)->addDay()));
    }

    /** This month: records, amount (and its share of completed payments), crypto refunds, top merchant. */
    private function refundKpis(?int $merchantId): array
    {
        $from = now()->startOfMonth();
        $month = Refund::where('created_at', '>=', $from)->when($merchantId, fn ($q) => $q->where('merchant_id', $merchantId));
        $live = (clone $month)->where('status', '!=', 'canceled');
        $amount = (int) (clone $live)->sum('amount_jpy');
        $sales = (int) Payment::whereIn('status', ['confirmed', 'overpaid'])->where('confirmed_at', '>=', $from)
            ->when($merchantId, fn ($q) => $q->where('merchant_id', $merchantId))->sum('total_jpy');
        $crypto = (clone $live)->whereIn('method', ['crypto_same', 'crypto_other']);
        $top = $merchantId ? null : (clone $live)->toBase()->selectRaw('merchant_id, count(*) as n')->groupBy('merchant_id')->orderByDesc('n')->first();

        return [
            'count' => (clone $month)->count(), 'pending' => (clone $month)->where('status', 'pending')->count(),
            'amount' => $amount, 'share' => $sales > 0 ? round($amount / $sales * 100, 1) : null,
            'crypto' => (clone $crypto)->count(), 'matched' => (clone $crypto)->where('chain_status', 'matched')->count(),
            'top' => $top ? [Merchant::find($top->merchant_id), (int) $top->n] : null,
        ];
    }

    /** No receiving or refund addresses in the file (it travels by e-mail and spreadsheets); TxIDs are public. */
    private function refundCsv(Builder $q, bool $admin, string $name): StreamedResponse
    {
        $header = array_merge(['返金ID', '記録日時', '返金日'], $admin ? ['加盟店コード', '店舗名'] : [],
            ['決済ID', '決済の請求額（円）', '状態', '範囲', '理由', '返金方法', '返金額（円）', '通貨', '数量', 'トランザクションID', 'チェーン照合', 'メモ', '取消理由']);

        return Csv::download($name, $header, function ($write) use ($q, $admin) {
            $q->with(['payment:id,public_id,total_jpy', 'merchant:id,code,store_name'])->orderByDesc('id')
                ->chunkById(500, function ($rows) use ($write, $admin) {
                    foreach ($rows as $r) {
                        $write(array_merge([$r->public_id, $r->created_at->format('Y-m-d H:i:s'), $r->refunded_at?->format('Y-m-d')],
                            $admin ? [$r->merchant?->code, $r->merchant?->store_name] : [],
                            [$r->payment?->public_id, $r->payment?->total_jpy, Refund::STATUS[$r->status][0] ?? $r->status, $r->scope === 'full' ? '全額' : '一部',
                                Refund::REASONS[$r->reason] ?? $r->reason, Refund::METHODS[$r->method] ?? $r->method, $r->amount_jpy, $r->currency,
                                $r->currency && $r->crypto_amount !== null ? PaymentView::amount($r->crypto_amount, $r->currency) : '', $r->tx_hash,
                                $r->chain_status ? (Refund::CHAIN[$r->chain_status][0] ?? $r->chain_status) : '', $r->memo, $r->cancel_reason]));
                    }
                });
        });
    }
}
