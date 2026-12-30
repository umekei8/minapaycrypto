<?php

namespace App\Services\Banking;

use App\Models\AgentJoinFee;
use App\Models\AgentSettlement;
use App\Models\AuditLog;
use App\Models\BankDeposit;
use App\Models\BusinessCardOrder;
use App\Models\FeeInvoice;
use App\Models\MerchantInitialFee;
use App\Models\TerminalOrder;
use App\Services\Agents\JoinFees;
use App\Services\BusinessCards\BusinessCardOrders;
use App\Services\Merchants\OnlineFees;
use App\Services\Terminals\TerminalOrders;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Money owed to the operator by bank transfer, and recording its payment: プラットフォーム利用料の請求書,
 * 端末注文, 名刺注文, 代理店加盟金, オンライン初期費用 and 代理店精算書 (when the monthly fee exceeds the rewards). Each document tells the
 * payer what to put before the transfer name; those codes are the reconciliation keys. A payment recorded by
 * mistake (a wrong bank match) is reverted with unpay() where that has no effects that cannot be undone.
 */
class Receivables
{
    public const TYPES = ['fee' => '利用料', 'order' => '端末注文', 'card' => '名刺注文', 'join' => '加盟金', 'online' => 'オンライン初期費用', 'settlement' => '代理店精算'];

    private const MODELS = ['fee' => FeeInvoice::class, 'order' => TerminalOrder::class, 'card' => BusinessCardOrder::class, 'join' => AgentJoinFee::class,
        'online' => MerchantInitialFee::class, 'settlement' => AgentSettlement::class];

    /** Audit actions of a reverted payment, per type. */
    private const UNPAID_ACTIONS = ['fee' => 'fee_invoice.unpaid', 'order' => 'terminal_order.unpaid', 'card' => 'business_card_order.unpaid',
        'join' => 'agent_join_fee.unpaid', 'online' => 'merchant_initial_fee.unpaid', 'settlement' => 'agent_settlement.unpaid'];

    public function __construct(private JoinFees $joinFees, private TerminalOrders $orders, private BusinessCardOrders $cards, private OnlineFees $onlineFees) {}

    public static function find(string $type, int $id): ?Model
    {
        return isset(self::MODELS[$type]) ? (self::MODELS[$type])::find($id) : null;
    }

    /** Transfer names compare in half-width upper case, without spaces and hyphens. */
    public static function normalize(?string $s): string
    {
        return preg_replace('/[\s\-‐ｰ－]/u', '', mb_strtoupper(mb_convert_kana((string) $s, 'as')));
    }

    /**
     * Unpaid documents, each with: type, id, number, party (code and name), amount, due_on, keys (codes the payer was told
     * to put first; the merchant / agent code also matches its fee invoices, join fee and settlements), url.
     *
     * @return Collection<int, array>
     */
    public function open(): Collection
    {
        $rows = collect();
        foreach (FeeInvoice::with('merchant')->where('status', 'unpaid')->get() as $d) {
            $rows->push($this->row('fee', $d, $d->merchant->code, $d->merchant->company, $d->total_jpy, [$d->merchant->code, $d->number], route('admin.fee-invoices.show', $d)));
        }
        foreach (TerminalOrder::with('agent')->where('status', 'unpaid')->get() as $d) {
            $rows->push($this->row('order', $d, $d->agent->code, $d->agent->company, $d->total_jpy, [$d->number], route('admin.terminal-orders.show', $d)));
        }
        foreach (BusinessCardOrder::with('agent')->where('status', 'unpaid')->get() as $d) {
            $rows->push($this->row('card', $d, $d->agent->code, $d->agent->company, $d->total_jpy, [$d->transferRef()], route('admin.business-card-orders.show', $d)));
        }
        foreach (AgentJoinFee::with('agent')->where('status', 'unpaid')->get() as $d) {
            $rows->push($this->row('join', $d, $d->agent->code, $d->agent->company, $d->amount_jpy, [$d->number, $d->agent->code], route('admin.join-fees.show', $d)));
        }
        foreach (MerchantInitialFee::with('merchant')->where('status', 'unpaid')->get() as $d) {
            $rows->push($this->row('online', $d, $d->merchant->code, $d->merchant->company, $d->amount_jpy, [$d->number, $d->merchant->code], route('admin.initial-fees.show', $d)));
        }
        foreach (AgentSettlement::with('agent')->where('kind', 'invoice')->where('status', 'unpaid')->get() as $d) {
            $rows->push($this->row('settlement', $d, $d->agent->code, $d->agent->company, $d->amount(), [$d->agent->code, $d->number], route('admin.agent-settlements.show', $d)));
        }

        return $rows->sortBy('due_on')->values();
    }

    /** Records the payment of an unpaid document, with the same effects as the document's own 入金 button. False if it was not unpaid. */
    public function pay(string $type, Model $doc, string $paidOn, ?string $note, object $by): bool
    {
        if ($type === 'join') {
            if ($doc->fresh()->status !== 'unpaid') {
                return false;
            }

            // false when it stopped being unpaid meanwhile
            return $this->joinFees->markPaid($doc, $paidOn, $note, $by);
        }
        if ($type === 'card') {
            return $this->cards->markPaid($doc, $paidOn, $note, $by);
        }
        if ($type === 'online') {
            // Lifts the merchant's live block; false when it stopped being unpaid meanwhile.
            return $this->onlineFees->markPaid($doc, $paidOn, $note, $by);
        }
        $done = DB::transaction(function () use ($type, $doc, $paidOn, $note, $by) {
            $doc = $doc::lockForUpdate()->find($doc->getKey());
            // A payout statement is money the operator owes the agent: an incoming transfer can never settle it.
            if (! $doc || $doc->status !== 'unpaid' || ($type === 'settlement' && $doc->kind !== 'invoice')) {
                return null;
            }
            $doc->update(['status' => 'paid', 'paid_on' => $paidOn, 'payment_note' => $note]);
            $action = ['fee' => 'fee_invoice.paid', 'order' => 'terminal_order.paid', 'settlement' => 'agent_settlement.paid'][$type];
            AuditLog::record($action, $by, $doc, ['status' => 'unpaid'], ['status' => 'paid', 'paid_on' => $paidOn], $note);

            return $doc;
        });
        if ($done && $type === 'order') {
            $this->orders->mail($done, 'paid');
        }

        return (bool) $done;
    }

    /**
     * Reverts a recorded payment to unpaid (入金の取り消し, e.g. a bank match to the wrong document) and returns every
     * bank deposit matched to the document to 未照合, in one transaction. Refused, with what to do instead, when the
     * document has moved on (shipped, in production, canceled) or the payment had effects that cannot be undone
     * (a join fee that started the agent or fixed a referral reward).
     *
     * @return int deposits returned to 未照合
     *
     * @throws DomainException with a message for the operator
     */
    public function unpay(string $type, Model $doc, string $reason, object $by): int
    {
        return DB::transaction(function () use ($type, $doc, $reason, $by) {
            $doc = $doc::lockForUpdate()->find($doc->getKey()) ?? throw new DomainException('書類が見つかりません。');
            $name = self::TYPES[$type].' '.$doc->number;
            $set = ['status' => 'unpaid', 'paid_on' => null, 'payment_note' => null];
            if ($doc->status !== 'paid') {
                throw new DomainException(match (true) {
                    $doc->status === 'unpaid' => "{$name} は未入金です。",
                    $doc->status === 'canceled' => "{$name} はキャンセル済みのため、未入金に戻せません。入金済みの代金は「要返金」として返金で対応してください。",
                    default => "{$name} はすでに「".(defined($doc::class.'::STATUS') ? ($doc::STATUS[$doc->status][0] ?? $doc->status) : $doc->status).'」に進んでいるため、未入金に戻せません。'
                        .'入金が誤りの場合は、注文を止めたうえで代理店と調整し、手作業で対応してください。',
                });
            }
            if ($type === 'settlement' && $doc->kind !== 'invoice') {
                throw new DomainException("{$name} は運営からの支払いのため、入金として取り消せません。");
            }
            if (in_array($type, ['fee', 'online'], true) && $doc->agent_settlement_id) {
                throw new DomainException("{$name} の入金で確定した紹介報酬が代理店精算に含まれているため、未入金に戻せません。"
                    .'入金が誤りの場合は、紹介報酬と代理店精算の扱いを確認したうえで、手作業で対応してください。');
            }
            if ($type === 'join') {
                $this->assertJoinFeeRevertible($doc, $name);
                $set += ['referral_rate' => null, 'referral_amount' => null];
            }
            $doc->update($set);
            AuditLog::record(self::UNPAID_ACTIONS[$type], $by, $doc, ['status' => 'paid'], ['status' => 'unpaid'], $reason);
            if ($type === 'online') {
                // Live payments stop again until the fee is paid.
                $this->onlineFees->setBlocked($doc->merchant, true, $by, '入金の取り消し（'.$doc->number.'）：'.$reason);
            }

            $deposits = BankDeposit::where('target_type', $type)->where('target_id', $doc->getKey())->where('status', 'matched')->lockForUpdate()->get();
            foreach ($deposits as $d) {
                $d->update(['status' => 'unmatched', 'reason' => mb_substr('照合を取り消しました（'.$name.'）：'.$reason, 0, 255),
                    'target_type' => null, 'target_id' => null, 'matched_by' => null, 'decided_by' => $by->id ?? null, 'decided_at' => now()]);
                AuditLog::record('bank_deposit.unmatched', $by, $d, ['status' => 'matched', 'target' => $type.':'.$doc->number], ['status' => 'unmatched'], $reason);
            }

            return $deposits->count();
        });
    }

    /** A join fee payment starts a waiting agent and fixes the referrer's reward; neither is undone automatically. */
    private function assertJoinFeeRevertible(AgentJoinFee $fee, string $name): void
    {
        if ($fee->referrer_agent_id || $fee->referral_amount !== null) {
            throw new DomainException("{$name} は入金の確認で紹介報酬が確定しているため、未入金に戻せません（代理店精算に含まれている場合があります）。"
                .'入金が誤りの場合は、紹介報酬と代理店の扱いを確認したうえで、手作業で対応してください。');
        }
        $activated = AuditLog::where('action', 'agent.activated')->where('subject_type', 'Agent')->where('subject_id', $fee->agent_id)
            ->where('reason', '加盟金の入金確認')->exists();
        if ($activated) {
            throw new DomainException("{$name} の入金確認で代理店 {$fee->agent?->code} の利用が始まっているため、未入金に戻せません（利用開始は自動では戻せません）。"
                .'入金が誤りの場合は、代理店管理で代理店の扱い（利用停止など）を決めたうえで、手作業で対応してください。');
        }
    }

    private function row(string $type, Model $d, string $code, string $name, int $amount, array $keys, string $url): array
    {
        return ['type' => $type, 'id' => $d->id, 'number' => $d->number, 'code' => $code, 'name' => $name, 'amount' => $amount,
            'due_on' => $d->due_on?->toDateString(), 'keys' => array_values(array_unique(array_map([self::class, 'normalize'], $keys))), 'url' => $url];
    }
}
