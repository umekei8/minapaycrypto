<?php

namespace App\Services\Terminals;

use App\Mail\TerminalOrderMail;
use App\Models\Agent;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\ProductPrice;
use App\Models\TerminalOrder;
use App\Services\Billing\FeeBilling;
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

    public function __construct(private FeeBilling $billing, private Shipping $shipping) {}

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
            // Serialize numbering: lock the agent row, then take the next number.
            Agent::whereKey($user->agent_id)->lockForUpdate()->first();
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
