<?php

namespace App\Services\Merchants;

use App\Mail\MerchantInitialFeeMail;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantInitialFee;
use App\Models\MonthClose;
use App\Models\ProductPrice;
use App\Models\TaxRate;
use App\Services\Agents\Settlements;
use App\Services\Billing\FeeBilling;
use App\Services\Billing\Numbering;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Fees of the オンラインのみ plan (API included; owner, 2026-12-23). 端末のみ and 端末＋オンライン have none.
 *
 * - オンライン初期費用: invoiced when an application with usage "online" is approved, paid by bank transfer within
 *   DUE_DAYS. Until it is paid the merchant is "live blocked" (merchants.online_initial_fee_pending): test mode
 *   works, live online payments are refused (API error initial_fee_unpaid). Payment, or a waiver by the operator,
 *   lifts the block. Voiding an invoice keeps the block (a new invoice can be issued, or the fee waived).
 * - オンライン月額費用: a line of the monthly platform-fee invoice (FeeBilling), in full for every month in which the
 *   online-only plan is in effect on at least one day (merchants.online_fees_from / online_fees_until), the
 *   starting month and suspended months included. A null online_fees_from means no online fees (merchants
 *   registered before the fees were decided, until the operator sets the month).
 * - Plan changes (change request or admin edit): to オンラインのみ, no initial fee and the monthly fee from that
 *   month; away from it, the month of the change is still charged in full and the following months are not.
 */
class OnlineFees
{
    public const DUE_DAYS = 14;

    public const STALE = '状態が変わったため操作できませんでした。画面を更新してください。';

    /** Merchant portal: shown in the banner and where a live action is refused. */
    public const PORTAL_MESSAGE = 'オンライン初期費用のお支払いを確認できるまで、本番の決済（決済リンク・請求書・HTMLタグ決済・API・本番のWebhook）はご利用いただけません。テストモード（テストキー sk_test_）はご利用いただけます。';

    /** Merchant API (error code initial_fee_unpaid). */
    public const API_MESSAGE = 'オンライン初期費用のお支払いを確認できるまで、本番の決済は作成できません。テストキー（sk_test_）はご利用いただけます。';

    /** Customer-facing pages: no operator or contract details. */
    public const CUSTOMER_MESSAGE = 'このお店では現在、オンラインでのお支払いを受け付けていません。';

    public function __construct(private FeeBilling $billing) {}

    public static function initialPrice($date = null): ?ProductPrice
    {
        return ProductPrice::for('online_initial_fee', $date);
    }

    public static function monthlyPrice($date = null): ?ProductPrice
    {
        return ProductPrice::for('online_monthly_fee', $date);
    }

    /** Tax-inclusive amounts in force today, for the screens where a plan is chosen: [initial, monthly]. */
    public static function priceTexts(): array
    {
        $yen = fn (?ProductPrice $p) => '¥'.number_format($p?->amountInclTax() ?? 0);

        return [$yen(self::initialPrice()), $yen(self::monthlyPrice())];
    }

    /** What prevents issuing an initial fee invoice for the merchant now. */
    public function blockers(Merchant $merchant): array
    {
        $out = [];
        if ($merchant->usage !== 'online') {
            $out[] = 'オンライン初期費用は「オンラインのみ」の加盟店だけが対象です。';
        }
        if ((self::initialPrice()?->amountInclTax() ?? 0) <= 0) {
            $out[] = 'オンライン初期費用の価格がマスタにありません（0円）。';
        }
        if (MerchantInitialFee::where('merchant_id', $merchant->id)->where('status', '!=', 'void')->exists()) {
            $out[] = 'オンライン初期費用の請求書は発行済みです。';
        }
        if (in_array('', array_map(fn ($v) => trim((string) $v), $this->billing->issuer()), true)) {
            $out[] = '請求書の発行元（利用料の月次請求 → 発行元）が未登録です。';
        }
        if (! TaxRate::inForceOn(today())->exists()) {
            $out[] = '消費税率が未登録です。';
        }

        return $out;
    }

    /**
     * An approved application with usage online: the merchant is created live blocked with online fees from today
     * (see approvalAttributes) and the invoice is issued and mailed now when it can be (else from the merchant page).
     */
    public static function approvalAttributes(string $usage): array
    {
        return $usage === 'online' ? ['online_fees_from' => today()->toDateString(), 'online_initial_fee_pending' => true] : [];
    }

    public function issue(Merchant $merchant, object $by): ?MerchantInitialFee
    {
        if ($this->blockers($merchant)) {
            return null;
        }
        $price = self::initialPrice();
        $rate = (string) TaxRate::inForceOn(today())->first()->rate;
        $amount = $price->amountInclTax();
        $fee = DB::transaction(function () use ($merchant, $by, $rate, $amount) {
            $n = Numbering::next('OF', fn () => (int) MerchantInitialFee::pluck('number')->map(fn ($v) => (int) substr($v, 3))->max());
            $fee = MerchantInitialFee::create([
                'number' => sprintf('OF-%04d', $n), 'merchant_id' => $merchant->id, 'amount_jpy' => $amount, 'tax_rate' => $rate,
                'tax_jpy' => Settlements::includedTax($amount, $rate), 'issuer' => $this->billing->issuer(),
                'issued_on' => today(), 'due_on' => today()->addDays(self::DUE_DAYS),
            ]);
            AuditLog::record('merchant_initial_fee.issued', $by, $fee, null, ['merchant' => $merchant->code, 'amount_jpy' => $amount]);

            return $fee;
        });
        $this->mail($fee);

        return $fee;
    }

    /** Records the payment and lifts the live block. False, changing nothing, when the invoice is no longer unpaid. */
    public function markPaid(MerchantInitialFee $fee, string $paidOn, ?string $note, object $by): bool
    {
        $done = DB::transaction(function () use ($fee, $paidOn, $note, $by) {
            $fee = MerchantInitialFee::lockForUpdate()->find($fee->id);
            if (! $fee || $fee->status !== 'unpaid') {
                return false;
            }
            $fee->update(['status' => 'paid', 'paid_on' => $paidOn, 'payment_note' => $note]);
            AuditLog::record('merchant_initial_fee.paid', $by, $fee, ['status' => 'unpaid'], ['status' => 'paid', 'paid_on' => $paidOn], $note);

            return true;
        });
        if (! $done) {
            return false;
        }
        $fee->refresh();
        if ($this->setBlocked($fee->merchant, false, $by, 'オンライン初期費用の入金確認（'.$fee->number.'）')) {
            $this->mail($fee, 'paid');
        }

        return true;
    }

    /** Voids an unpaid invoice (the live block stays). False, changing nothing, when it is no longer unpaid. */
    public function void(MerchantInitialFee $fee, string $reason, object $by): bool
    {
        return DB::transaction(function () use ($fee, $reason, $by) {
            $fee = MerchantInitialFee::lockForUpdate()->find($fee->id);
            if (! $fee || $fee->status !== 'unpaid') {
                return false;
            }
            $fee->update(['status' => 'void', 'voided_at' => now()]);
            AuditLog::record('merchant_initial_fee.voided', $by, $fee, ['status' => 'unpaid'], ['status' => 'void'], $reason);

            return true;
        });
    }

    /** Sets or lifts the live block (payment, waiver, a reverted payment). Returns whether it changed. */
    public function setBlocked(Merchant $merchant, bool $blocked, object $by, string $reason): bool
    {
        return DB::transaction(function () use ($merchant, $blocked, $by, $reason) {
            $m = Merchant::lockForUpdate()->find($merchant->id);
            if (! $m || $m->online_initial_fee_pending === $blocked) {
                return false;
            }
            $m->update(['online_initial_fee_pending' => $blocked]);
            AuditLog::record($blocked ? 'merchant.live_blocked' : 'merchant.live_unblocked', $by, $m,
                ['online_initial_fee_pending' => ! $blocked], ['online_initial_fee_pending' => $blocked], $reason);
            $merchant->online_initial_fee_pending = $blocked;

            return true;
        });
    }

    /**
     * A plan change that took effect today (approved change request or admin edit). Called inside the caller's
     * transaction, after the merchant's usage was updated. Returns the fields changed here.
     */
    public function usageChanged(Merchant $merchant, ?string $from, ?string $to, object $by): array
    {
        if ($from === $to) {
            return [];
        }
        $values = [];
        $today = today();
        if ($to === 'online') {
            // No initial fee on a plan change; the monthly fee starts this month.
            if (! $merchant->online_fees_from) {
                $values = ['online_fees_from' => $today->toDateString(), 'online_fees_until' => null];
            } elseif ($merchant->online_fees_until) {
                // Back to online: continuous when no whole month passed without it, else a new start this month.
                $values = $merchant->online_fees_until->gte($today->copy()->startOfMonth()->subMonthNoOverflow())
                    ? ['online_fees_until' => null] : ['online_fees_from' => $today->toDateString(), 'online_fees_until' => null];
            }
        } elseif ($from === 'online' && $merchant->online_fees_from && ! $merchant->online_fees_until) {
            // The month of the change is charged in full; nothing after it.
            $values = ['online_fees_until' => $today->toDateString()];
        }
        if ($values) {
            $before = ['online_fees_from' => $merchant->online_fees_from?->toDateString(), 'online_fees_until' => $merchant->online_fees_until?->toDateString()];
            $merchant->update($values);
            AuditLog::record('merchant.online_fees_updated', $by, $merchant, $before, $values, 'ご利用方法の変更（'.(Merchant::USAGES[$from] ?? $from).' → '.(Merchant::USAGES[$to] ?? $to).'）');
        }

        return $values;
    }

    /**
     * Online-only monthly fees of a month per merchant, tax-exclusive (merchant id => yen). The price is the one in
     * force on the last day of the month; without one the amount is 0 (FeeBilling::blockers stops the close).
     *
     * @return array<int, int>
     */
    public function monthlyFor(string $period, ?int $merchantId = null): array
    {
        [$from, $to] = MonthClose::range($period);
        $amount = (int) (self::monthlyPrice($to->copy()->subDay())?->amount_excl_tax ?? 0);
        $out = [];
        Merchant::whereNotNull('online_fees_from')->where('online_fees_from', '<', $to->toDateString())
            ->where(fn ($q) => $q->whereNull('online_fees_until')->orWhere('online_fees_until', '>=', $from->toDateString()))
            ->when($merchantId, fn ($q) => $q->whereKey($merchantId))->orderBy('id')->pluck('id')
            ->each(function ($id) use (&$out, $amount) {
                $out[(int) $id] = $amount;
            });

        return $out;
    }

    /** Merchants charged in the month while no monthly price is in force on its last day. */
    public function missingMonthlyPrice(string $period): bool
    {
        return ! self::monthlyPrice(MonthClose::range($period)[1]->subDay()) && $this->monthlyFor($period) !== [];
    }

    public function mail(MerchantInitialFee $fee, ?string $step = null): bool
    {
        $email = $fee->merchant?->email;
        if (! $email) {
            return false;
        }
        try {
            Mail::to($email)->send(new MerchantInitialFeeMail($fee, $step));
            if ($step === null) {
                $fee->forceFill(['mailed_at' => now()])->save();
            }

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** The first month the monthly fee applies, as people read it (2027年1月), or null. */
    public static function fromLabel(Merchant $m): ?string
    {
        return $m->online_fees_from ? Carbon::parse($m->online_fees_from)->format('Y年n月') : null;
    }
}
