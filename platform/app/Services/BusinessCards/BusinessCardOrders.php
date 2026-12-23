<?php

namespace App\Services\BusinessCards;

use App\Mail\BusinessCardOrderMail;
use App\Mail\BusinessCardOrderReceivedMail;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\BusinessCardOrder;
use App\Services\Billing\FeeBilling;
use App\Services\Billing\OrderRefunds;
use App\Support\Prefectures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Business card orders by agents (名刺発注). Paid by bank transfer to the operator's account
 * (the invoice issuer's 振込先), then produced and shipped by the operator from the order data.
 *
 * Prices are fixed by the owner (2026-12) and are tax-inclusive, so they are kept here rather
 * than in the price master:
 *  - 名刺 1,100円（税込） per box (個)
 *  - 送料 240円（税込） per started group of 3 boxes: shipping = ceil(quantity / 3) × 240
 * The consumption tax shown is the 10% included in the total: floor(total × 10 / 110).
 */
class BusinessCardOrders
{
    /** Price of one box (個), tax-inclusive. */
    public const UNIT_PRICE = 1100;

    /** Shipping per started group of BOXES_PER_SHIPPING boxes, tax-inclusive. */
    public const SHIPPING_PER_GROUP = 240;

    public const BOXES_PER_SHIPPING = 3;

    /** Consumption tax rate included in the prices (percent). */
    public const TAX_PERCENT = 10;

    public const MAX_QUANTITY = 30;

    /** Days from the order date to the payment due date. */
    public const DUE_DAYS = 7;

    /** Payee fields the agent needs to pay; ordering is closed while one is empty. */
    private const PAYEE_FIELDS = ['company', 'bank'];

    public function __construct(private FeeBilling $billing, private OrderRefunds $refunds) {}

    /** What prevents ordering now (shown to admins; agents see a short notice). */
    public function blockers(): array
    {
        $out = [];
        $issuer = $this->billing->issuer();
        foreach (self::PAYEE_FIELDS as $k) {
            if (trim((string) ($issuer[$k] ?? '')) === '') {
                $out[] = '請求書の発行元：'.FeeBilling::ISSUER_FIELDS[$k].'が未設定です。';
            }
        }

        return $out;
    }

    /** @return array{quantity: int, unit: int, subtotal: int, shipping: int, total: int, tax: int} all tax-inclusive */
    public static function quote(int $quantity): array
    {
        $subtotal = self::UNIT_PRICE * $quantity;
        $shipping = self::SHIPPING_PER_GROUP * intdiv($quantity + self::BOXES_PER_SHIPPING - 1, self::BOXES_PER_SHIPPING);
        $total = $subtotal + $shipping;

        return ['quantity' => $quantity, 'unit' => self::UNIT_PRICE, 'subtotal' => $subtotal, 'shipping' => $shipping, 'total' => $total,
            'tax' => intdiv($total * self::TAX_PERCENT, 100 + self::TAX_PERCENT)];
    }

    /** The payee shown on the order (copied onto it): the invoice issuer's company and bank account. */
    public function payee(): array
    {
        $i = $this->billing->issuer();

        return ['company' => (string) $i['company'], 'postal' => (string) $i['postal'], 'address' => (string) $i['address'],
            'registration_number' => (string) $i['registration_number'], 'bank' => (string) $i['bank']];
    }

    /**
     * @param  array  $card  BusinessCardOrder::CARD_FIELDS keys
     * @param  array  $shipTo  name, postal, address, phone (domestic)
     */
    public function place(AgentUser $user, int $quantity, array $card, array $shipTo): BusinessCardOrder
    {
        if ($this->blockers() || $quantity < 1 || $quantity > self::MAX_QUANTITY || ! Prefectures::of($shipTo['address'] ?? null)) {
            throw new RuntimeException('Ordering is not possible.');
        }
        $q = self::quote($quantity);
        $card = array_map(fn ($v) => trim((string) $v), array_intersect_key($card, BusinessCardOrder::CARD_FIELDS));
        $order = DB::transaction(function () use ($user, $quantity, $card, $shipTo, $q) {
            // The number comes from a locked counter (Billing\Numbering), held until this transaction ends.
            $order = BusinessCardOrder::create([
                'number' => BusinessCardOrder::nextNumber(), 'agent_id' => $user->agent_id, 'ordered_by' => $user->id, 'quantity' => $quantity,
                'unit_price_jpy' => $q['unit'], 'subtotal_jpy' => $q['subtotal'], 'shipping_jpy' => $q['shipping'], 'total_jpy' => $q['total'],
                'tax_jpy' => $q['tax'], 'card' => $card, 'ship_to' => $shipTo, 'payee' => $this->payee(), 'due_on' => today()->addDays(self::DUE_DAYS),
            ]);
            AuditLog::record('business_card_order.placed', $user, $order, null, ['quantity' => $quantity, 'total_jpy' => $q['total']]);

            return $order;
        });
        $this->mail($order, 'placed');
        $this->notifyOperator($order);

        return $order;
    }

    /** Payment received (bank transfer checked by the operator). False when the order is no longer unpaid. */
    public function markPaid(BusinessCardOrder $order, string $paidOn, ?string $note, object $by): bool
    {
        return $this->move($order, ['unpaid'], 'paid', ['paid_on' => $paidOn, 'payment_note' => $note], 'business_card_order.paid', $by, mail: 'paid');
    }

    public function produce(BusinessCardOrder $order, object $by): bool
    {
        return $this->move($order, ['paid'], 'producing', ['producing_at' => now()], 'business_card_order.producing', $by);
    }

    public function ship(BusinessCardOrder $order, string $carrier, ?string $trackingNo, object $by): bool
    {
        return $this->move($order, ['producing'], 'shipped', ['carrier' => $carrier, 'tracking_no' => $trackingNo, 'shipped_at' => now()],
            'business_card_order.shipped', $by, mail: 'shipped');
    }

    /** States an order can still be canceled from (by the agent or the operator): once 手配中, no longer. */
    public const CANCELABLE = ['unpaid', 'paid'];

    /** Cancels before 手配中. A paid order becomes 要返金 and the operator is mailed (see Billing\OrderRefunds). */
    public function cancel(BusinessCardOrder $order, string $reason, object $by): bool
    {
        $done = $this->move($order, self::CANCELABLE, 'canceled',
            fn (BusinessCardOrder $locked) => ['canceled_at' => now(), 'cancel_reason' => $reason] + OrderRefunds::onCancel($locked),
            'business_card_order.canceled', $by, reason: $reason, mail: 'canceled');
        if ($done && $order->refund_status === 'pending') {
            $this->refunds->notify($order);
        }

        return $done;
    }

    /** Why an order cannot be canceled now (shown instead of an error page). */
    public static function cancelRefusal(BusinessCardOrder $order): string
    {
        return match ($order->fresh()?->status) {
            'producing' => '手配中のためキャンセルできません。',
            'shipped' => '発送済みのためキャンセルできません。',
            'canceled' => 'このご注文はすでにキャンセルされています。',
            default => '状態が変わったため操作できませんでした。画面を更新してください。',
        };
    }

    /**
     * Moves the order from one of $from to $to atomically, audit-logs it and mails the agent.
     *
     * @param  array|callable(BusinessCardOrder): array  $set  columns, or a function of the locked order returning them
     */
    private function move(BusinessCardOrder $order, array $from, string $to, array|callable $set, string $action, object $by, ?string $reason = null, ?string $mail = null): bool
    {
        $moved = DB::transaction(function () use ($order, $from, $to, $set, $action, $by, $reason) {
            $locked = BusinessCardOrder::lockForUpdate()->find($order->id);
            if (! $locked || ! in_array($locked->status, $from, true)) {
                return false;
            }
            $before = $locked->status;
            $set = is_callable($set) ? $set($locked) : $set;
            $locked->update(['status' => $to] + $set);
            $after = ['status' => $to] + array_filter($set, fn ($v) => is_scalar($v));
            AuditLog::record($action, $by, $locked, ['status' => $before], $after, $reason);

            return true;
        });
        if ($moved) {
            $order->refresh();
            if ($mail) {
                $this->mail($order, $mail);
            }
        }

        return $moved;
    }

    /** Sends a notice to the agent's contact address; a mail failure never undoes the change. */
    public function mail(BusinessCardOrder $order, string $kind): bool
    {
        try {
            Mail::to($order->agent->email)->send(new BusinessCardOrderMail($order, $kind));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Tells the operator (card@…) about a new order; a mail failure never undoes the order. */
    public function notifyOperator(BusinessCardOrder $order): bool
    {
        try {
            Mail::to((string) config('operator.business_card_order_email'))->send(new BusinessCardOrderReceivedMail($order));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
