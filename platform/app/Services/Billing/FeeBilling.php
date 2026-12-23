<?php

namespace App\Services\Billing;

use App\Mail\FeeInvoiceMail;
use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Models\FeeInvoice;
use App\Models\Merchant;
use App\Models\MonthClose;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Services\Merchants\OnlineFees;
use App\Services\Rates\RateService;
use App\Support\PaymentView;
use App\Support\Tax;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Monthly platform-fee billing (the "利用料と月次請求" page of the mockup):
 * each completed payment carries its fee in crypto; after the month ends the rates are
 * fetched (draft), an operator confirms them, and every merchant with fees gets a yen
 * invoice: per currency floor(fee × rate), plus the オンライン月額費用 of online-only merchants
 * (Merchants\OnlineFees, tax-exclusive; such a merchant gets an invoice even without payments),
 * consumption tax once on the subtotal (truncated), issued on confirmation and due at the end of
 * the following month.
 */
class FeeBilling
{
    public const ISSUER_FIELDS = ['company' => '会社名', 'postal' => '郵便番号', 'address' => '住所',
        'registration_number' => '登録番号（適格請求書）', 'bank' => '振込先口座'];

    public function __construct(private RateService $rates) {}

    /**
     * Completed payments of a period per merchant and currency: count, received qty, fee.
     *
     * @return array<int, array<string, array{count:int, qty:string, fee:string}>>
     */
    public function totals(string $period, ?int $merchantId = null): array
    {
        [$from, $to] = MonthClose::range($period);
        $rows = Payment::whereIn('status', ['confirmed', 'overpaid'])->where('confirmed_at', '>=', $from)->where('confirmed_at', '<', $to)
            ->when($merchantId, fn ($q) => $q->where('merchant_id', $merchantId))
            ->get(['merchant_id', 'currency', 'received_amount', 'fee_crypto']);
        $sum = fn ($list, $field) => (string) $list->reduce(fn (BigDecimal $s, $p) => $s->plus($p->{$field} ?? 0), BigDecimal::zero());
        $out = [];
        foreach ($rows->groupBy('merchant_id') as $mid => $list) {
            foreach (PaymentView::COINS as $c) {
                $l = $list->where('currency', $c);
                if ($l->isNotEmpty()) {
                    $out[$mid][$c] = ['count' => $l->count(), 'qty' => $sum($l, 'received_amount'), 'fee' => $sum($l, 'fee_crypto')];
                }
            }
        }

        return $out;
    }

    /** Lines priced at the given rates, plus the online monthly fee (tax-exclusive yen), with the subtotal, tax and total in yen. */
    public function price(array $lines, array $rates, string $taxRate, int $onlineMonthly = 0): array
    {
        $subtotal = $onlineMonthly;
        foreach ($lines as $c => $l) {
            $rate = $rates[$c]['rate'] ?? null;
            $yen = $rate === null ? null : (int) (string) BigDecimal::of($l['fee'])->multipliedBy($rate)->toScale(0, RoundingMode::Down);
            $lines[$c] = $l + ['rate' => $rate, 'yen' => $yen];
            $subtotal += $yen ?? 0;
        }
        $tax = Tax::of($subtotal, $taxRate);

        return ['lines' => $lines, 'online_monthly' => $onlineMonthly, 'subtotal' => $subtotal, 'tax' => $tax, 'total' => $subtotal + $tax];
    }

    /**
     * What a month bills per merchant: payment fee lines and the online monthly fee, merchants with either.
     *
     * @return array<int, array{lines: array, online_monthly: int}>
     */
    public function billables(string $period, ?int $merchantId = null): array
    {
        $totals = $this->totals($period, $merchantId);
        $monthly = app(OnlineFees::class)->monthlyFor($period, $merchantId);
        $out = [];
        foreach (array_unique([...array_keys($totals), ...array_keys($monthly)]) as $id) {
            $out[$id] = ['lines' => $totals[$id] ?? [], 'online_monthly' => $monthly[$id] ?? 0];
        }
        ksort($out);

        return $out;
    }

    /** Offered currencies, plus any other one with confirmed payments in the month (so its fee is priced). */
    public function closingCurrencies(string $period): array
    {
        [$from, $to] = MonthClose::range($period);
        $used = Payment::whereIn('status', ['confirmed', 'overpaid'])->where('confirmed_at', '>=', $from)->where('confirmed_at', '<', $to)
            ->distinct()->pluck('currency')->filter()->all();

        return array_values(array_intersect(PaymentView::COINS, [...PaymentView::coins(), ...$used]));
    }

    /** Creates or refreshes the draft of a month with freshly fetched rates. */
    public function prepare(string $period): MonthClose
    {
        $close = MonthClose::firstOrNew(['period' => $period]);
        if ($close->exists && $close->isConfirmed()) {
            throw new RuntimeException('Already confirmed.');
        }
        // The confirmed rate is the sources' average to the sen, so the invoice shows exactly the rate used.
        $rates = array_map(fn ($r) => ['rate' => (string) BigDecimal::of($r['rate'])->toScale(2, RoundingMode::HalfUp)] + $r,
            $this->rates->forClosing($this->closingCurrencies($period)));
        $close->fill(['status' => 'draft', 'rates' => $rates, 'rates_fetched_at' => now()])->save();

        return $close;
    }

    public function issuer(): array
    {
        return array_merge(array_fill_keys(array_keys(self::ISSUER_FIELDS), ''), (array) Setting::get('invoice_issuer', []));
    }

    /** What still prevents confirming: an unfinished month, issuer details, missing rates. */
    public function blockers(MonthClose $close): array
    {
        $out = [];
        [, $end] = MonthClose::range($close->period);
        if ($end->isFuture()) {
            $out[] = MonthClose::label($close->period).'はまだ終わっていません。';
        }
        foreach ($this->issuer() as $k => $v) {
            if (trim((string) $v) === '') {
                $out[] = '請求書の発行元：'.self::ISSUER_FIELDS[$k].'が未設定です。';
            }
        }
        if (! $this->taxRateFor($close->period)) {
            $out[] = '対象月の消費税率がマスタにありません。';
        }
        if (app(OnlineFees::class)->missingMonthlyPrice($close->period)) {
            $out[] = '対象月のオンライン月額費用の価格がマスタにありません。';
        }
        $used = collect($this->totals($close->period))->flatMap(fn ($l) => array_keys($l))->unique();
        foreach ($used as $c) {
            if (! isset($close->rates[$c])) {
                $out[] = "{$c} の確定レートがありません（再取得してください）。";
            }
        }

        return $out;
    }

    /**
     * Confirms the rates and issues the invoices (mailed after commit).
     *
     * @return list<FeeInvoice>
     */
    public function confirm(MonthClose $close, AdminUser $by): array
    {
        if ($close->isConfirmed() || $this->blockers($close)) {
            throw new RuntimeException('Not confirmable.');
        }
        [, $end] = MonthClose::range($close->period);
        $due = $end->copy()->endOfMonth()->toDateString();
        $taxRate = $this->taxRateFor($close->period);
        $issuer = $this->issuer();

        $invoices = DB::transaction(function () use ($close, $by, $due, $taxRate, $issuer) {
            $close = MonthClose::lockForUpdate()->findOrFail($close->id);
            if ($close->isConfirmed()) {
                throw new RuntimeException('Already confirmed.');
            }
            $close->update(['status' => 'confirmed', 'confirmed_at' => now(), 'confirmed_by' => $by->id]);
            $yymm = substr(str_replace('-', '', $close->period), 2);
            $created = [];
            foreach ($this->billables($close->period) as $merchantId => $b) {
                $priced = $this->price($b['lines'], $close->rates, $taxRate, $b['online_monthly']);
                if ($priced['total'] === 0) {
                    continue;
                }
                $created[] = FeeInvoice::create([
                    'number' => sprintf('INV-%s-%04d', $yymm, count($created) + 1), 'merchant_id' => $merchantId,
                    'month_close_id' => $close->id, 'period' => $close->period, 'lines' => $priced['lines'], 'online_monthly_jpy' => $priced['online_monthly'], 'issuer' => $issuer,
                    'subtotal_jpy' => $priced['subtotal'], 'tax_rate' => $taxRate, 'tax_jpy' => $priced['tax'], 'total_jpy' => $priced['total'],
                    'issued_on' => today(), 'due_on' => $due,
                ]);
            }
            AuditLog::record('month_close.confirmed', $by, $close, null,
                ['rates' => array_map(fn ($r) => $r['rate'], $close->rates), 'invoices' => count($created)]);

            return $created;
        });
        foreach ($invoices as $invoice) {
            $this->mail($invoice);
        }

        return $invoices;
    }

    /**
     * Issues a new invoice in place of a voided one: same merchant and month, recalculated from the month's
     * payments with the month's confirmed rates and tax rate, the current issuer details and a new number.
     * Only the latest voided invoice of a month can be reissued, and only while the month has no live invoice.
     *
     * @throws \DomainException with a message for the operator
     */
    public function reissue(FeeInvoice $void, string $dueOn, AdminUser $by, string $reason): FeeInvoice
    {
        foreach ($this->issuer() as $k => $v) {
            if (trim((string) $v) === '') {
                throw new \DomainException('請求書の発行元：'.self::ISSUER_FIELDS[$k].'が未設定です。');
            }
        }
        $invoice = DB::transaction(function () use ($void, $dueOn, $by, $reason) {
            $void = FeeInvoice::lockForUpdate()->findOrFail($void->id);
            if ($void->status !== 'void') {
                throw new \DomainException('再発行できるのは、取り消した請求書です。');
            }
            $siblings = FeeInvoice::where('merchant_id', $void->merchant_id)->where('period', $void->period)->lockForUpdate()->get();
            if ($siblings->contains(fn ($i) => $i->status !== 'void' || $i->reissued_from_id === $void->id)) {
                throw new \DomainException('この月の請求書は、すでに再発行されています。');
            }
            $close = MonthClose::findOrFail($void->month_close_id);
            $taxRate = $this->taxRateFor($void->period);
            if (! $taxRate) {
                throw new \DomainException('対象月の消費税率がマスタにありません。');
            }
            $lines = $this->totals($void->period, $void->merchant_id)[$void->merchant_id] ?? [];
            // The monthly fee as billed on the voided invoice (the plan of that month does not change afterwards).
            $monthly = (int) $void->online_monthly_jpy;
            foreach (array_keys($lines) as $c) {
                if (! isset($close->rates[$c])) {
                    throw new \DomainException("{$c} の確定レートがありません。");
                }
            }
            $priced = $this->price($lines, $close->rates, $taxRate, $monthly);
            if ($priced['total'] === 0) {
                throw new \DomainException('対象月の利用料がないため、再発行できません。');
            }
            $prefix = 'INV-'.substr(str_replace('-', '', $void->period), 2).'-';
            $last = FeeInvoice::where('number', 'like', $prefix.'%')->lockForUpdate()->pluck('number')
                ->map(fn ($n) => (int) substr($n, strlen($prefix)))->max() ?? 0;
            $new = FeeInvoice::create([
                'number' => sprintf('%s%04d', $prefix, $last + 1), 'merchant_id' => $void->merchant_id, 'month_close_id' => $close->id,
                'reissued_from_id' => $void->id, 'period' => $void->period, 'lines' => $priced['lines'], 'online_monthly_jpy' => $priced['online_monthly'], 'issuer' => $this->issuer(),
                'subtotal_jpy' => $priced['subtotal'], 'tax_rate' => $taxRate, 'tax_jpy' => $priced['tax'], 'total_jpy' => $priced['total'],
                'issued_on' => today(), 'due_on' => $dueOn,
            ]);
            AuditLog::record('fee_invoice.reissued', $by, $new, ['number' => $void->number, 'total_jpy' => $void->total_jpy],
                ['number' => $new->number, 'total_jpy' => $new->total_jpy], $reason);

            return $new;
        });
        $this->mail($invoice);

        return $invoice;
    }

    /** The consumption tax rate in force on the last day of the period, or null. */
    public function taxRateFor(string $period): ?string
    {
        $rate = TaxRate::inForceOn(MonthClose::range($period)[1]->subDay())->first()?->rate;

        return $rate === null ? null : (string) $rate;
    }

    /** A yen rate as printed: thousands separators, sen only when there are any (¥14,552,300 / ¥340.12). */
    public static function rateText(string $rate): string
    {
        $r = BigDecimal::of($rate)->toScale(2, RoundingMode::HalfUp);

        return '¥'.number_format((float) (string) $r, $r->getFractionalPart() === '00' ? 0 : 2);
    }

    /** A crypto amount with all its digits (up to 10 decimals, trailing zeros dropped). */
    public static function cryptoText(string $amount): string
    {
        $t = rtrim(rtrim((string) BigDecimal::of($amount)->toScale(10, RoundingMode::Down), '0'), '.');

        return $t === '' ? '0' : $t;
    }

    public function mail(FeeInvoice $invoice): bool
    {
        $email = $invoice->merchant?->email;
        if (! $email) {
            return false;
        }
        try {
            Mail::to($email)->send(new FeeInvoiceMail($invoice));
            $invoice->forceFill(['mailed_at' => now()])->save();

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** This month's fees so far for a merchant, priced at the current rates (an estimate). */
    public function estimate(Merchant $merchant): array
    {
        $period = now()->format('Y-m');
        $lines = $this->totals($period, $merchant->id)[$merchant->id] ?? [];
        $rates = [];
        foreach (array_keys($lines) as $c) {
            if ($r = $this->rates->current($c)) {
                $rates[$c] = ['rate' => $r['rate']];
            }
        }
        $taxRate = (string) TaxRate::inForceOn(today())->firstOrFail()->rate;
        $monthly = app(OnlineFees::class)->monthlyFor($period, $merchant->id)[$merchant->id] ?? 0;

        return $this->price($lines, $rates, $taxRate, $monthly) + ['period' => $period, 'tax_rate' => $taxRate];
    }
}
