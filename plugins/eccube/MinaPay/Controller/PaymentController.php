<?php

namespace Plugin\MinaPay\Controller;

use Eccube\Controller\AbstractController;
use Eccube\Entity\Master\OrderStatus;
use Eccube\Entity\Order;
use Eccube\Repository\Master\OrderStatusRepository;
use Eccube\Repository\OrderRepository;
use Eccube\Service\CartService;
use Eccube\Service\OrderHelper;
use Eccube\Service\PurchaseFlow\PurchaseContext;
use Eccube\Service\PurchaseFlow\PurchaseFlow;
use Plugin\MinaPay\Repository\ConfigRepository;
use Plugin\MinaPay\Repository\MinaPayPaymentRepository;
use Plugin\MinaPay\Service\Api;
use Plugin\MinaPay\Service\ApiException;
use Plugin\MinaPay\Service\Method\MinaPayCrypto;
use Plugin\MinaPay\Service\OrderUpdater;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/** Where the customer comes back from the payment page, and where MinaPay Crypto posts its signed events. */
class PaymentController extends AbstractController
{
    private OrderRepository $orders;

    private MinaPayPaymentRepository $links;

    private Api $api;

    private OrderUpdater $updater;

    private CartService $cart;

    private PurchaseFlow $purchaseFlow;

    private OrderStatusRepository $statuses;

    private ConfigRepository $configs;

    public function __construct(OrderRepository $orders, MinaPayPaymentRepository $links, Api $api, OrderUpdater $updater, CartService $cart,
        PurchaseFlow $shoppingPurchaseFlow, OrderStatusRepository $statuses, ConfigRepository $configs)
    {
        $this->orders = $orders;
        $this->links = $links;
        $this->api = $api;
        $this->updater = $updater;
        $this->cart = $cart;
        $this->purchaseFlow = $shoppingPurchaseFlow;
        $this->statuses = $statuses;
        $this->configs = $configs;
    }

    /**
     * success_url: the payment finished (or was detected). The status is read from the API, never from the URL.
     *
     * @Route("/shopping/minapay/return/{order}", name="minapay_return", requirements={"order"="\d+"}, methods={"GET"})
     */
    public function back(Request $request, int $order)
    {
        $Order = $this->ownOrder($order);
        if (! $Order) {
            // Reloaded after the order was completed (the cart is gone), or another browser: nothing to show here.
            return $this->redirectToRoute('homepage');
        }
        $link = $this->links->findOneBy(['order_id' => $Order->getId()]);
        if (! $link) {
            return $this->redirectToRoute('shopping_error');
        }
        try {
            $payment = $this->api->request('GET', '/v1/payments/'.rawurlencode($link->getPaymentId()));
        } catch (ApiException $e) {
            $this->addError('お支払いの状態を確認できませんでした。時間をおいてページを再読み込みしてください。');

            return $this->redirectToRoute('shopping_error');
        }
        $placed = $this->updater->apply($Order, $link, $payment, true);
        if (! $placed) {
            // Not paid yet (the customer came back early): back to the payment page while it is open.
            if (in_array($payment['status'], MinaPayCrypto::OPEN, true) && ! empty($payment['checkout_url'])) {
                return $this->redirect($payment['checkout_url']);
            }
            $this->addError('お支払いが完了しませんでした。もう一度お手続きください。');

            return $this->redirectToRoute('shopping');
        }
        $this->cart->clear();
        $this->session->set(OrderHelper::SESSION_ORDER_ID, $Order->getId());

        return $this->redirectToRoute('shopping_complete');
    }

    /**
     * cancel_url: the customer left the payment page. The order goes back to the checkout.
     *
     * @Route("/shopping/minapay/cancel/{order}", name="minapay_cancel", requirements={"order"="\d+"}, methods={"GET"})
     */
    public function cancel(int $order)
    {
        $Order = $this->ownOrder($order);
        if ($Order && $Order->getOrderStatus()->getId() === OrderStatus::PENDING) {
            $this->purchaseFlow->rollback($Order, new PurchaseContext(null, $Order->getCustomer()));
            $Order->setOrderStatus($this->statuses->find(OrderStatus::PROCESSING));
            $this->entityManager->flush();
        }
        $this->addWarning('暗号資産でのお支払いを取りやめました。お支払い方法を選び直せます。');

        return $this->redirectToRoute('shopping');
    }

    /**
     * Signed events from MinaPay Crypto (register this URL in the merchant portal).
     *
     * @Route("/minapay/webhook", name="minapay_webhook", methods={"POST"})
     */
    public function webhook(Request $request): Response
    {
        $event = Api::verifyWebhook((string) $request->getContent(), (string) $request->headers->get('MinaPay-Signature', ''),
            (string) $this->configs->get()->getWebhookSecret());
        if (! $event) {
            return new Response('', 400);
        }
        if (strpos($event['type'], 'payment.') === 0) {
            $payment = $event['data']['object'];
            $link = $this->links->findOneBy(['payment_id' => (string) $payment['id']]);
            $Order = $link ? $this->orders->find($link->getOrderId()) : null;
            if ($Order && (string) ($payment['metadata']['eccube_order_id'] ?? '') === (string) $Order->getId()) {
                $this->updater->apply($Order, $link, $payment, true);
            }
        }

        return new Response('', 200);
    }

    /** The order only when it belongs to this browser's checkout (the cart's pre-order id). */
    private function ownOrder(int $id): ?Order
    {
        $Order = $this->orders->find($id);
        $pre = $this->cart->getPreOrderId();
        if (! $Order || ! $pre || $Order->getPreOrderId() !== $pre) {
            return null;
        }

        return $Order;
    }
}
