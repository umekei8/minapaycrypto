<?php

namespace App\Services\Marketing;

use App\Models\Merchant;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Services\Dashboard\Stats;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Live MAP: completed live payments placed at the prefecture of the merchant's registered
 * address (not the customer's location), with breakdowns by region, coin, industry and hour.
 */
class LiveMap
{
    public const PERIODS = ['hour' => 'リアルタイム（直近60分）', 'today' => '今日', 'month' => '今月'];

    private ?array $geo = null;

    /** The prefecture outline data (public/geo/jp.json). */
    public function geo(): array
    {
        return $this->geo ??= json_decode((string) file_get_contents(public_path('geo/jp.json')), true);
    }

    /** The prefecture an address starts with, or null. */
    public function prefecture(?string $address): ?string
    {
        $a = preg_replace('/^[\s　]*(〒?\s*\d{3}-?\d{4}[\s　]*)?/u', '', (string) $address);
        foreach ($this->geo()['prefectures'] as $p) {
            if (str_starts_with($a, $p['name'])) {
                return $p['name'];
            }
        }

        return null;
    }

    public function since(string $period): Carbon
    {
        return match ($period) {
            'hour' => now()->subHour(),
            'today' => now()->startOfDay(),
            default => now()->startOfMonth(),
        };
    }

    /** Completed live payments of the period with their merchant's prefecture and industry. */
    public function payments(string $period, ?string $currency, ?string $industry): Collection
    {
        $rows = Payment::query()->join('merchants', 'merchants.id', '=', 'payments.merchant_id')
            ->whereIn('payments.status', Stats::COMPLETED)->where('payments.livemode', true)
            ->where('payments.confirmed_at', '>=', $this->since($period))
            ->when($currency, fn ($q) => $q->where('payments.currency', $currency))
            ->when($industry, fn ($q) => $q->where('merchants.industry', $industry))
            ->orderBy('payments.confirmed_at')
            ->get(['payments.id', 'payments.public_id', 'payments.currency', 'payments.total_jpy', 'payments.received_amount', 'payments.channel',
                'payments.confirmed_at', 'payments.merchant_id', 'merchants.code as merchant_code', 'merchants.store_name', 'merchants.address', 'merchants.industry']);
        $prefs = [];
        foreach ($rows as $r) {
            $r->prefecture = $prefs[$r->merchant_id] ??= ($this->prefecture($r->address) ?? '不明');
        }

        return $rows;
    }

    public function summary(Collection $rows, string $period): array
    {
        $n = $rows->count();
        $byPref = $rows->countBy('prefecture')->sortDesc();
        $anchors = collect($this->geo()['prefectures'])->pluck('at', 'name');
        $recent = now()->subMinutes(10);

        // Wallets: the sending addresses of the payments' confirmed transactions.
        $senders = $n ? PaymentTransaction::whereIn('payment_id', $rows->pluck('id'))->where('status', 'confirmed')
            ->whereNotNull('from_address')->get(['payment_id', 'from_address']) : collect();
        $wallets = $senders->groupBy(fn ($t) => strtolower($t->from_address))->map(fn ($g) => $g->pluck('payment_id')->unique()->count());
        $newWallets = 0;
        if ($wallets->isNotEmpty()) {
            $since = $this->since($period);
            $old = PaymentTransaction::whereIn('from_address', $senders->pluck('from_address')->unique()->values())
                ->where('status', 'confirmed')->where('detected_at', '<', $since)->pluck('from_address')->map(fn ($a) => strtolower($a))->unique();
            $newWallets = $wallets->keys()->diff($old)->count();
        }
        $hours = array_fill(0, 24, 0);
        foreach ($rows as $r) {
            $hours[(int) $r->confirmed_at->format('G')]++;
        }

        return [
            'count' => $n,
            'points' => $byPref->filter(fn ($c, $p) => isset($anchors[$p]))->map(fn ($c, $p) => [
                'name' => $p, 'count' => $c, 'at' => $anchors[$p],
                'recent' => $rows->contains(fn ($r) => $r->prefecture === $p && $r->confirmed_at->gte($recent)),
            ])->values()->all(),
            'regions' => $byPref->all(),
            'coins' => $rows->groupBy('currency')->map(fn ($g) => ['count' => $g->count(), 'yen' => (int) $g->sum('total_jpy')])->sortByDesc('count')->all(),
            'industries' => $rows->countBy(fn ($r) => Merchant::INDUSTRIES[$r->industry] ?? 'その他')->sortDesc()->all(),
            'hours' => $hours,
            'average' => $n ? (int) round($rows->avg('total_jpy')) : null,
            'wallets' => $wallets->count(),
            'repeat_rate' => $wallets->count() ? round($wallets->filter(fn ($c) => $c > 1)->count() / $wallets->count(), 4) : null,
            'new_wallets' => $newWallets,
            'new_merchants' => Merchant::where('created_at', '>=', now()->startOfMonth())->count(),
        ];
    }
}
