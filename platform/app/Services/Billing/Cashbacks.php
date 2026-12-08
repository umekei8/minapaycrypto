<?php

namespace App\Services\Billing;

use App\Mail\CashbackMail;
use App\Models\AdminUser;
use App\Models\CashbackTier;
use App\Models\Merchant;
use App\Models\MerchantCashback;
use App\Models\MonthClose;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\Agents\Rewards;
use App\Services\Agents\Settlements;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * 加盟店キャッシュバック (mockup s-reward): the n-th completed payment of the month earns the n-th tier's
 * rate (the last tier for every later one), on its yen value at its own rate (received qty × applied rate,
 * truncated), truncated per payment. Refunded payments count (owner, 2026-12). Closed at month end;
 * a total under the minimum payout is carried to the next month, otherwise paid at the end of the next month.
 */
class Cashbacks
{
    /** @return array{period:string, rows:Collection, count:int, base:int, amount:int, carried_in:int, total:int} */
    public function forMonth(Merchant $merchant, string $period): array
    {
        [$from, $to] = MonthClose::range($period);
        $payments = Payment::where('merchant_id', $merchant->id)->whereIn('status', ['confirmed', 'overpaid'])
            ->where('confirmed_at', '>=', $from)->where('confirmed_at', '<', $to)->orderBy('confirmed_at')->orderBy('id')
            ->get(['id', 'public_id', 'currency', 'received_amount', 'rate_jpy', 'confirmed_at']);
        $rows = $payments->values()->map(function (Payment $p, int $i) {
            $yen = Rewards::yen((string) $p->received_amount, (string) $p->rate_jpy);
            $rate = CashbackTier::rateFor($i + 1, $p->confirmed_at);

            return ['nth' => $i + 1, 'payment' => $p->public_id, 'confirmed_at' => $p->confirmed_at->copy()->setTimezone('Asia/Tokyo')->format('Y-m-d H:i'),
                'currency' => $p->currency, 'qty' => (string) $p->received_amount, 'yen' => $yen, 'rate' => $rate,
                'amount' => (int) (string) BigDecimal::of($yen)->multipliedBy($rate)->toScale(0, RoundingMode::Down)];
        });
        $amount = (int) $rows->sum('amount');
        $carried = $this->carriedInto($merchant->id, $period);

        return ['period' => $period, 'rows' => $rows, 'count' => $rows->count(), 'base' => (int) $rows->sum('yen'),
            'amount' => $amount, 'carried_in' => $carried, 'total' => $amount + $carried];
    }

    public static function minPayout(): int
    {
        return (int) Setting::get('cashback_min_payout', 0);
    }

    /** What the latest earlier statement carried over (0 if it was paid out). */
    public function carriedInto(int $merchantId, string $period): int
    {
        $prev = MerchantCashback::where('merchant_id', $merchantId)->where('period', '<', $period)->orderByDesc('period')->first();

        return $prev && $prev->status === 'carried' ? (int) $prev->total_jpy : 0;
    }

    public function blockers(string $period): array
    {
        [$from, $to] = MonthClose::range($period);
        $out = [];
        if ($to->isFuture()) {
            $out[] = MonthClose::label($period).'はまだ終わっていません（月末締め）。';
        }
        // Months are closed in order, so carried amounts are never skipped.
        $prev = $from->copy()->subMonthNoOverflow()->format('Y-m');
        if ($this->pending($prev)->isNotEmpty()) {
            $out[] = '先に'.MonthClose::label($prev).'分を確定してください。';
        }

        return $out;
    }

    /** Merchants still to confirm for the period: completed payments in the month, or an amount carried into it. */
    public function pending(string $period): Collection
    {
        [$from, $to] = MonthClose::range($period);
        $done = MerchantCashback::where('period', $period)->pluck('merchant_id');
        $withPayments = Payment::whereIn('status', ['confirmed', 'overpaid'])->where('confirmed_at', '>=', $from)->where('confirmed_at', '<', $to)
            ->distinct()->pluck('merchant_id');
        $carrying = MerchantCashback::where('status', 'carried')->where('period', '<', $period)
            ->whereRaw('period = (select max(c2.period) from merchant_cashbacks c2 where c2.merchant_id = merchant_cashbacks.merchant_id and c2.period < ?)', [$period])
            ->pluck('merchant_id');

        return Merchant::whereIn('id', $withPayments->merge($carrying)->unique()->diff($done)->values()->all() ?: [0])->orderBy('code')->get();
    }

    /** @return list<MerchantCashback> */
    public function confirm(string $period, AdminUser $by): array
    {
        if ($this->blockers($period)) {
            throw new \RuntimeException('The period cannot be confirmed yet.');
        }
        $min = self::minPayout();
        $created = DB::transaction(function () use ($period, $by, $min) {
            $out = [];
            foreach ($this->pending($period) as $merchant) {
                $c = $this->forMonth($merchant, $period);
                $status = $c['total'] === 0 ? 'none' : ($c['total'] >= $min ? 'unpaid' : 'carried');
                $out[] = MerchantCashback::create([
                    'number' => MerchantCashback::nextNumber($period), 'merchant_id' => $merchant->id, 'period' => $period,
                    'payment_count' => $c['count'], 'base_jpy' => $c['base'], 'amount_jpy' => $c['amount'],
                    'carried_in_jpy' => $c['carried_in'], 'total_jpy' => $c['total'], 'status' => $status,
                    'details' => $c['rows']->all(), 'bank' => $status === 'unpaid' ? $merchant->bank_account : null,
                    'due_on' => Settlements::dueOn($period), 'confirmed_by' => $by->id,
                ]);
            }

            return $out;
        });
        foreach ($created as $s) {
            if ($s->status === 'unpaid') {
                $this->mail($s);
            }
        }

        return $created;
    }

    public function mail(MerchantCashback $s): bool
    {
        try {
            Mail::to($s->merchant->email)->send(new CashbackMail($s));
            $s->forceFill(['notified_at' => now()])->save();

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
