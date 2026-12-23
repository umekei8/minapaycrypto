<?php

namespace App\Services\Terminals;

use App\Mail\TerminalOrderMail;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\ProductPrice;
use App\Models\TerminalOrder;
use App\Services\Billing\FeeBilling;
use App\Services\Billing\OrderRefunds;
use App\Support\Prefectures;
use App\Support\Tax;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Terminal purchases by agents. Prices come from the price master (代理店への卸価格 per unit,
 * tax-exclusive, in force on the order date) and 送料 once per order by the delivery prefecture
 * (Shipping; domestic only); consumption tax is computed once per tax rate on the order total
 * and truncated (qualified invoice rule).
 */
class TerminalOrders
{
    public const MAX_QUANTITY = 100;

    /** Days from the order date to the payment due date. */
    public const DUE_DAYS = 7;

    /** States the agent can cancel from (before payment) and the operator can cancel from (before shipping). */
    public const AGENT_CANCELABLE = ['unpaid'];

    public const ADMIN_CANCELABLE = ['unpaid', 'paid', 'preparing'];

    /** Shown when an order changed between loading the page and pressing a button. */
    public const STALE = '状態が変わったため操作できませんでした。画面を更新してください。';

    public function __construct(private FeeBilling $billing, private Shipping $shipping, private OrderRefunds $refunds) {}

    /** What prevents ordering now (shown to admins; agents see a short notice). */
    public function blockers(): array
    {
        $out = [];
        foreach (['agent_wholesale' => '代理店への卸価格', 'shipping' => '送料（全国一律）'] as $item => $label) {
            if (! ProductPrice::for($item)) {
                $out[] = "料率・ランクマスタで「{$label}」が未設定です。";
            }
        }
        foreach ($this->billing->issuer() as $k => $v) {
            if (trim((string) $v) === '') {
                $out[] = '請求書の発行元：'.FeeBilling::ISSUER_FIELDS[$k].'が未設定です。';
            }
        }

        return $out;
    }

    /**
     * @param  ?string  $prefecture  delivery prefecture (null: the nationwide rate, for the price list)
     * @return array{lines: list<array>, taxes: array, subtotal: int, tax: int, total: int}
     */
    public function quote(int $quantity, ?string $prefecture = null): array
    {
        $p = ProductPrice::for('agent_wholesale') ?? throw new RuntimeException('Price not set: agent_wholesale');
        $s = $this->shipping->for($prefecture) ?? throw new RuntimeException('Price not set: shipping');
        $lines = [
            ['label' => 'MinaPay 決済端末（ZCS Z108）', 'qty' => $quantity, 'unit' => $p->amount_excl_tax, 'amount' => $p->amount_excl_tax * $quantity, 'tax_rate' => (string) $p->tax_rate],
            ['label' => $s['label'], 'qty' => 1, 'unit' => $s['amount'], 'amount' => $s['amount'], 'tax_rate' => $s['tax_rate']],
        ];
        $taxes = [];
        foreach (collect($lines)->groupBy('tax_rate') as $rate => $ls) {
            $base = $ls->sum('amount');
            $taxes[$rate] = ['base' => $base, 'tax' => Tax::of($base, (string) $rate)];
        }
        $subtotal = array_sum(array_column($lines, 'amount'));
        $tax = array_sum(array_column($taxes, 'tax'));

        return ['lines' => $lines, 'taxes' => $taxes, 'subtotal' => $subtotal, 'tax' => $tax, 'total' => $subtotal + $tax];
    }

    public function place(AgentUser $user, int $quantity, array $shipTo): TerminalOrder
    {
        $prefecture = Prefectures::of($shipTo['address'] ?? null);
        if ($this->blockers() || $quantity < 1 || $quantity > self::MAX_QUANTITY || ! $prefecture) {
            throw new RuntimeException('Ordering is not possible.');
        }
        $q = $this->quote($quantity, $prefecture);
        $order = DB::transaction(function () use ($user, $quantity, $shipTo, $q) {
            // The number comes from a locked counter (Billing\Numbering), held until this transaction ends.
            $order = TerminalOrder::create([
                'number' => TerminalOrder::nextNumber(), 'agent_id' => $user->agent_id, 'ordered_by' => $user->id, 'quantity' => $quantity,
                'lines' => $q['lines'], 'taxes' => $q['taxes'], 'subtotal_jpy' => $q['subtotal'], 'tax_jpy' => $q['tax'], 'total_jpy' => $q['total'],
                'ship_to' => $shipTo, 'issuer' => $this->billing->issuer(), 'issued_on' => today(), 'due_on' => today()->addDays(self::DUE_DAYS),
            ]);
            AuditLog::record('terminal_order.placed', $user, $order, null, ['quantity' => $quantity, 'total_jpy' => $q['total']]);

            return $order;
        });
        $this->mail($order, 'placed');

        return $order;
    }

    /**
     * Cancels the order if its status is still one of $from. Terminals registered for it and not yet installed are removed.
     * A paid order becomes 要返金 and the operator is mailed (see Billing\OrderRefunds).
     */
    public function cancel(TerminalOrder $order, array $from, string $reason, ?string $auditReason, object $by): bool
    {
        $done = $this->move($order, $from, 'canceled', fn (TerminalOrder $locked) => ['canceled_at' => now(), 'cancel_reason' => $reason] + OrderRefunds::onCancel($locked),
            'terminal_order.canceled', $by, $auditReason, fn (TerminalOrder $locked) => $locked->terminals()->whereNull('merchant_id')->delete());
        if ($done) {
            $this->mail($order, 'canceled');
            if ($order->refund_status === 'pending') {
                $this->refunds->notify($order);
            }
        }

        return $done;
    }

    public function ship(TerminalOrder $order, string $carrier, ?string $trackingNo, object $by): bool
    {
        $done = $this->move($order, ['preparing'], 'shipped', ['carrier' => $carrier, 'tracking_no' => $trackingNo, 'shipped_at' => now()], 'terminal_order.shipped', $by);
        if ($done) {
            $this->mail($order, 'shipped');
        }

        return $done;
    }

    public function delivered(TerminalOrder $order, object $by): bool
    {
        return $this->move($order, ['shipped'], 'delivered', ['delivered_at' => now()], 'terminal_order.delivered', $by);
    }

    /**
     * Moves the order from one of $from to $to under a row lock, audit-logs it and refreshes $order. False when the
     * status changed meanwhile (another operator, the agent, or a bank match was faster).
     *
     * @param  array|callable(TerminalOrder): array  $set  columns, or a function of the locked order returning them
     * @param  ?callable(TerminalOrder): mixed  $then  more work inside the same transaction
     */
    public function move(TerminalOrder $order, array $from, string $to, array|callable $set, string $action, object $by, ?string $reason = null, ?callable $then = null): bool
    {
        $moved = DB::transaction(function () use ($order, $from, $to, $set, $action, $by, $reason, $then) {
            $locked = TerminalOrder::lockForUpdate()->find($order->id);
            if (! $locked || ! in_array($locked->status, $from, true)) {
                return false;
            }
            $before = $locked->status;
            $set = is_callable($set) ? $set($locked) : $set;
            $locked->update(['status' => $to] + $set);
            if ($then) {
                $then($locked);
            }
            AuditLog::record($action, $by, $locked, ['status' => $before], ['status' => $to] + array_filter($set, fn ($v) => is_scalar($v)), $reason);

            return true;
        });
        if ($moved) {
            $order->refresh();
        }

        return $moved;
    }

    /** Sends a notice to the agent's contact address; a mail failure never undoes the change. */
    public function mail(TerminalOrder $order, string $kind): bool
    {
        try {
            Mail::to($order->agent->email)->send(new TerminalOrderMail($order, $kind));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
