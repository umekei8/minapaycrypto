<?php

namespace App\Services\Banking;

use App\Models\AgentJoinFee;
use App\Models\AgentSettlement;
use App\Models\AuditLog;
use App\Models\FeeInvoice;
use App\Models\TerminalOrder;
use App\Services\Agents\JoinFees;
use App\Services\Terminals\TerminalOrders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Money owed to the operator by bank transfer, and recording its payment: プラットフォーム利用料の請求書,
 * 端末注文, 代理店加盟金 and 代理店精算書 (when the monthly fee exceeds the rewards). Each document tells the
 * payer what to put before the transfer name; those codes are the reconciliation keys.
 */
class Receivables
{
    public const TYPES = ['fee' => '利用料', 'order' => '端末注文', 'join' => '加盟金', 'settlement' => '代理店精算'];

    private const MODELS = ['fee' => FeeInvoice::class, 'order' => TerminalOrder::class, 'join' => AgentJoinFee::class, 'settlement' => AgentSettlement::class];

    public function __construct(private JoinFees $joinFees, private TerminalOrders $orders) {}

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
        foreach (AgentJoinFee::with('agent')->where('status', 'unpaid')->get() as $d) {
            $rows->push($this->row('join', $d, $d->agent->code, $d->agent->company, $d->amount_jpy, [$d->number, $d->agent->code], route('admin.join-fees.show', $d)));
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
            $this->joinFees->markPaid($doc, $paidOn, $note, $by);

            return true;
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

    private function row(string $type, Model $d, string $code, string $name, int $amount, array $keys, string $url): array
    {
        return ['type' => $type, 'id' => $d->id, 'number' => $d->number, 'code' => $code, 'name' => $name, 'amount' => $amount,
            'due_on' => $d->due_on?->toDateString(), 'keys' => array_values(array_unique(array_map([self::class, 'normalize'], $keys))), 'url' => $url];
    }
}
