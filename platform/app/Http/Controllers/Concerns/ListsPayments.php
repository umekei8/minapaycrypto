<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Merchant;
use App\Models\Payment;
use App\Support\Chains;
use App\Support\Csv;
use App\Support\Input;
use App\Support\PaymentView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Filters and status tabs shared by the admin and merchant payment lists. */
trait ListsPayments
{
    /** tab => [label, statuses] */
    public const TABS = [
        'all' => ['すべて', null],
        'confirmed' => ['完了', ['confirmed']],
        'detected' => ['承認待ち', ['detected']],
        'awaiting' => ['入金待ち', ['requires_currency', 'awaiting_payment']],
        'review' => ['要確認', ['underpaid', 'overpaid', 'failed']],
        'closed' => ['期限切れ・取消', ['expired', 'canceled']],
    ];

    /** The list query without the status tab, and the normalized filter values. */
    private function filtered(Request $request, Builder $q): array
    {
        $f = [
            'currency' => in_array($request->query('currency'), Chains::ALL, true) ? $request->query('currency') : null,
            'channel' => array_key_exists((string) $request->query('channel'), PaymentView::CHANNEL) ? $request->query('channel') : null,
            'from' => $this->date($request->query('from')),
            'to' => $this->date($request->query('to')),
            'mode' => array_key_exists((string) $request->query('mode'), PaymentView::MODE) ? $request->query('mode') : null,
            'q' => trim((string) $request->query('q')) ?: null,
            'tab' => array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'all',
        ];
        $q->when($f['currency'], fn ($q, $v) => $q->where('currency', $v))
            ->when($f['channel'], fn ($q, $v) => $q->where('channel', $v))
            ->when($f['mode'], fn ($q, $v) => $q->where('mode', $v))
            ->when($f['from'], fn ($q, $v) => $q->where('created_at', '>=', Carbon::parse($v)->startOfDay()))
            ->when($f['to'], fn ($q, $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()->startOfDay()))
            ->when($f['q'], fn ($q, $v) => $q->where(fn ($w) => $w->whereIn('public_id', array_unique([$v, Input::token($v)]))->orWhereIn('order_id', array_unique([$v, Input::token($v)]))));

        return $f;
    }

    /** Counts per tab and the page of the selected tab. */
    private function listing(Builder $q, array $f): array
    {
        $counts = (clone $q)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $tabs = [];
        foreach (self::TABS as $key => [$label, $statuses]) {
            $tabs[$key] = [$label, $statuses ? collect($statuses)->sum(fn ($s) => $counts[$s] ?? 0) : $counts->sum()];
        }
        $statuses = self::TABS[$f['tab']][1];
        $payments = $q->when($statuses, fn ($q, $s) => $q->whereIn('status', $s))
            ->orderByDesc('id')->simplePaginate(50)->withQueryString();

        return [$tabs, $payments];
    }

    /**
     * CSV of the filtered list (selected tab included), UTF-8 with BOM for Excel. Receiving addresses are not
     * included; the transaction hash is. $withMerchant adds the merchant columns (admin).
     */
    private function csvDownload(Builder $q, array $f, bool $withMerchant, string $name): StreamedResponse
    {
        $statuses = self::TABS[$f['tab']][1];
        $q->when($statuses, fn ($q, $s) => $q->whereIn('status', $s))->orderByDesc('id');

        return response()->streamDownload(function () use ($q, $withMerchant) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            Csv::put($out, array_merge(['決済ID', '作成日時', '完了日時'], $withMerchant ? ['加盟店コード', '店舗名', '代理店コード'] : [],
                ['チャネル', '注文番号', '状態', 'モード', '通貨', '請求数量', '受取数量', '金額（円）', '請求額（円）', '決済時レート（円）', '利用料（暗号資産）', '利用料の負担', 'TxID']));
            $merchants = [];
            $q->with('transactions:id,payment_id,tx_hash')->chunkById(500, function ($rows) use ($out, $withMerchant, &$merchants) {
                if ($withMerchant) {
                    $merchants += Merchant::with('agent:id,code')->whereIn('id', $rows->pluck('merchant_id')->unique()->diff(array_keys($merchants)))
                        ->get(['id', 'code', 'store_name', 'agent_id'])->keyBy('id')->all();
                }
                foreach ($rows as $p) {
                    $m = $merchants[$p->merchant_id] ?? null;
                    Csv::put($out, array_merge([$p->public_id, $p->created_at->format('Y-m-d H:i:s'), $p->confirmed_at?->format('Y-m-d H:i:s')],
                        $withMerchant ? [$m?->code, $m?->store_name, $m?->agent?->code] : [],
                        [PaymentView::CHANNEL[$p->channel] ?? $p->channel, $p->order_id, PaymentView::STATUS[$p->status][0] ?? $p->status,
                            PaymentView::MODE[$p->mode] ?? $p->mode, $p->currency,
                            $p->currency ? PaymentView::amount($p->crypto_amount, $p->currency) : '', $p->currency ? PaymentView::amount($p->received_amount, $p->currency) : '',
                            $p->amount_jpy, $p->total_jpy, $p->rate_jpy, $p->currency && $p->fee_crypto !== null ? PaymentView::amount($p->fee_crypto, $p->currency) : '',
                            $p->fee_payer === 'customer' ? 'お客様' : '加盟店', $p->transactions->pluck('tx_hash')->implode(' ')]));
                }
            });
            fclose($out);
        }, $name.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function date(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
    }
}
