<?php

namespace App\Services\Agents;

use App\Models\AgentRankHistory;
use App\Models\FeeInvoice;
use App\Models\MerchantInitialFee;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;

/**
 * Referral rewards on online-only plan fees (checklist 037): the online initial fee and the online monthly fee
 * count for the agent who referred the merchant, at the referral rate of that agent's rank in force on the paid
 * date (rank history), like agent join fees. The base is tax-inclusive, as join fees and the rank terms are:
 *  - initial fee: the invoice amount (tax-inclusive);
 *  - monthly fee: the online monthly line of a fee invoice (tax-exclusive) plus its tax, truncated.
 * The reward is fixed when the document is marked paid (from any screen or a bank import) and cleared when the
 * payment is reverted, which is refused once a settlement has paid it (Receivables::unpay).
 */
class OnlineFeeReferrals
{
    /** Attributes to set on a document that has just been marked paid (empty when nothing is due). */
    public static function onPaid(FeeInvoice|MerchantInitialFee $doc): array
    {
        $none = ['referral_agent_id' => null, 'referral_base' => null, 'referral_rate' => null, 'referral_amount' => null];
        $base = self::base($doc);
        $agent = $doc->merchant?->agent;
        if ($base <= 0 || ! $agent || ! $doc->paid_on) {
            return $none;
        }
        $on = Carbon::parse($doc->paid_on)->toDateString();
        $rate = (string) (AgentRankHistory::rankAt($agent, $on)?->termsOn($on)?->referral_rate ?? '0');

        return ['referral_agent_id' => $agent->id, 'referral_base' => $base, 'referral_rate' => $rate,
            'referral_amount' => (int) (string) BigDecimal::of($base)->multipliedBy($rate)->toScale(0, RoundingMode::Down)];
    }

    public static function cleared(): array
    {
        return ['referral_agent_id' => null, 'referral_base' => null, 'referral_rate' => null, 'referral_amount' => null];
    }

    /** Tax-inclusive yen the reward is computed on. */
    public static function base(FeeInvoice|MerchantInitialFee $doc): int
    {
        if ($doc instanceof MerchantInitialFee) {
            return (int) $doc->amount_jpy;
        }
        $monthly = (int) $doc->online_monthly_jpy;

        return $monthly <= 0 ? 0 : $monthly + (int) (string) BigDecimal::of($monthly)->multipliedBy((string) ($doc->tax_rate ?? '0'))->toScale(0, RoundingMode::Down);
    }

    /** Model hook: fixes the reward on unpaid → paid, clears it on paid → anything else. */
    public static function track(FeeInvoice|MerchantInitialFee $doc): void
    {
        if (! $doc->isDirty('status')) {
            return;
        }
        if ($doc->status === 'paid') {
            $doc->forceFill(self::onPaid($doc));
        } elseif ($doc->getOriginal('status') === 'paid' && $doc->agent_settlement_id === null) {
            $doc->forceFill(self::cleared());
        }
    }
}
