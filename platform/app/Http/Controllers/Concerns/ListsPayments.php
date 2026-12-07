<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Payment;
use App\Support\PaymentView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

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
            'currency' => in_array($request->query('currency'), ['BTC', 'ETH', 'SOL', 'XRP', 'JPYC'], true) ? $request->query('currency') : null,
            'channel' => array_key_exists((string) $request->query('channel'), PaymentView::CHANNEL) ? $request->query('channel') : null,
            'from' => $this->date($request->query('from')),
            'to' => $this->date($request->query('to')),
            'q' => trim((string) $request->query('q')) ?: null,
            'tab' => array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'all',
        ];
        $q->when($f['currency'], fn ($q, $v) => $q->where('currency', $v))
            ->when($f['channel'], fn ($q, $v) => $q->where('channel', $v))
            ->when($f['from'], fn ($q, $v) => $q->where('created_at', '>=', Carbon::parse($v)->startOfDay()))
            ->when($f['to'], fn ($q, $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()->startOfDay()))
            ->when($f['q'], fn ($q, $v) => $q->where(fn ($w) => $w->where('public_id', $v)->orWhere('order_id', $v)));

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

    private function date(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
    }
}
