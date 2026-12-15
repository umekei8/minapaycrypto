<?php

namespace Plugin\MinaPay\Service;

use Doctrine\ORM\EntityManagerInterface;
use Eccube\Entity\Master\OrderStatus;
use Eccube\Entity\Order;
use Eccube\Repository\Master\OrderStatusRepository;
use Eccube\Service\MailService;
use Eccube\Service\PurchaseFlow\PurchaseContext;
use Eccube\Service\PurchaseFlow\PurchaseFlow;
use Plugin\MinaPay\Entity\MinaPayPayment;

/**
 * Moves an EC-CUBE order along with its MinaPay Crypto payment. Used by the return page and the webhook.
 *
 *   PENDING (決済処理中) → detected: commit, NEW (新規受付) / confirmed, overpaid: commit, PAID (入金済み)
 *   PENDING → expired / canceled / failed: rollback, back to PROCESSING (購入処理中)
 *   NEW → confirmed / overpaid: PAID
 */
class OrderUpdater
{
    private EntityManagerInterface $em;

    private PurchaseFlow $purchaseFlow;

    private OrderStatusRepository $statuses;

    private MailService $mail;

    public function __construct(EntityManagerInterface $em, PurchaseFlow $shoppingPurchaseFlow, OrderStatusRepository $statuses, MailService $mail)
    {
        $this->em = $em;
        $this->purchaseFlow = $shoppingPurchaseFlow;
        $this->statuses = $statuses;
        $this->mail = $mail;
    }

    /** @return bool whether the order is now placed (NEW or PAID) */
    public function apply(Order $order, MinaPayPayment $link, array $payment, bool $sendMail): bool
    {
        $current = $order->getOrderStatus()->getId();
        $status = $payment['status'];
        $paid = in_array($status, ['confirmed', 'overpaid'], true);
        $what = $payment['currency'] ? sprintf('%s %s', $payment['received_amount'] ?: $payment['crypto_amount'], $payment['currency']) : '';
        $tx = ! empty($payment['transactions'][0]['tx_hash']) ? ' TxID '.$payment['transactions'][0]['tx_hash'] : '';

        if ($link->getStatus() === $status) {
            return in_array($current, [OrderStatus::NEW, OrderStatus::PAID], true) || $paid;
        }
        $link->setStatus($status);

        if ($current === OrderStatus::PENDING && ($paid || $status === 'detected')) {
            $this->purchaseFlow->commit($order, new PurchaseContext(null, $order->getCustomer()));
            $this->setStatus($order, $paid ? OrderStatus::PAID : OrderStatus::NEW);
            if ($paid) {
                $order->setPaymentDate(new \DateTime());
            }
            $this->note($order, $paid ? '支払いが確定しました（'.$what.'）。'.$tx : '送金を検知しました（'.$what.'）。承認を待っています。'.$tx);
            if ($status === 'overpaid') {
                $this->note($order, '過剰入金です。差額の返金は加盟店管理画面の返金記録で対応してください。');
            }
            $this->em->flush();
            if ($sendMail) {
                $this->mail->sendOrderMail($order);
                $this->em->flush();
            }

            return true;
        }
        if ($current === OrderStatus::NEW && $paid) {
            $this->setStatus($order, OrderStatus::PAID);
            $order->setPaymentDate(new \DateTime());
            $this->note($order, '支払いが確定しました（'.$what.'）。'.$tx);
        } elseif ($current === OrderStatus::PENDING && in_array($status, ['expired', 'canceled', 'failed'], true)) {
            $this->purchaseFlow->rollback($order, new PurchaseContext(null, $order->getCustomer()));
            $this->setStatus($order, OrderStatus::PROCESSING);
            $this->note($order, ['expired' => '支払期限を過ぎました。', 'canceled' => '決済が取り消されました。', 'failed' => '送金がチェーン上で無効になりました。'][$status]);
        } elseif ($status === 'underpaid') {
            $this->note($order, '入金が不足しています（受取 '.$what.'）。期限までお客様の追加送金を待ちます。');
        } elseif ($status === 'expired' && $current === OrderStatus::NEW) {
            $this->note($order, '支払期限を過ぎました（確定前の入金があります）。加盟店管理画面で確認してください。');
        }
        $this->em->flush();

        return in_array($order->getOrderStatus()->getId(), [OrderStatus::NEW, OrderStatus::PAID], true);
    }

    private function setStatus(Order $order, int $id): void
    {
        $order->setOrderStatus($this->statuses->find($id));
    }

    /** Appends a line to the order's internal memo (管理用メモ). */
    private function note(Order $order, string $text): void
    {
        $line = '['.date('Y-m-d H:i').'] みなペイ Crypto：'.$text;
        $order->setNote(trim(($order->getNote() ? $order->getNote()."\n" : '').$line));
    }
}
