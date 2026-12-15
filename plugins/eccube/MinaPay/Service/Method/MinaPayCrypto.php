<?php

namespace Plugin\MinaPay\Service\Method;

use Doctrine\ORM\EntityManagerInterface;
use Eccube\Entity\Master\OrderStatus;
use Eccube\Entity\Order;
use Eccube\Exception\ShoppingException;
use Eccube\Repository\BaseInfoRepository;
use Eccube\Repository\Master\OrderStatusRepository;
use Eccube\Service\Payment\PaymentDispatcher;
use Eccube\Service\Payment\PaymentMethodInterface;
use Eccube\Service\Payment\PaymentResult;
use Eccube\Service\PurchaseFlow\PurchaseContext;
use Eccube\Service\PurchaseFlow\PurchaseFlow;
use Plugin\MinaPay\Entity\MinaPayPayment;
use Plugin\MinaPay\Repository\MinaPayPaymentRepository;
use Plugin\MinaPay\Service\Api;
use Plugin\MinaPay\Service\ApiException;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * 暗号資産（みなペイ Crypto）: the order goes to 決済処理中 (PENDING) and the customer is sent to the
 * MinaPay Crypto payment page. The return page and the webhook finish it (OrderUpdater).
 */
class MinaPayCrypto implements PaymentMethodInterface
{
    /** Payment states that still accept money. */
    public const OPEN = ['requires_currency', 'awaiting_payment', 'detected', 'underpaid'];

    private ?Order $Order = null;

    private Api $api;

    private PurchaseFlow $purchaseFlow;

    private OrderStatusRepository $statuses;

    private MinaPayPaymentRepository $links;

    private EntityManagerInterface $em;

    private UrlGeneratorInterface $urls;

    private BaseInfoRepository $baseInfo;

    public function __construct(Api $api, PurchaseFlow $shoppingPurchaseFlow, OrderStatusRepository $statuses, MinaPayPaymentRepository $links,
        EntityManagerInterface $em, UrlGeneratorInterface $urls, BaseInfoRepository $baseInfo)
    {
        $this->api = $api;
        $this->purchaseFlow = $shoppingPurchaseFlow;
        $this->statuses = $statuses;
        $this->links = $links;
        $this->em = $em;
        $this->urls = $urls;
        $this->baseInfo = $baseInfo;
    }

    public function verify()
    {
        return (new PaymentResult())->setSuccess(true);
    }

    public function apply()
    {
        $order = $this->Order;
        $amount = (int) round((float) $order->getPaymentTotal());
        if ($amount < 1 || $amount > 10000000) {
            throw new ShoppingException('みなペイ Crypto で支払える金額は 1〜10,000,000 円です。');
        }
        $this->purchaseFlow->prepare($order, new PurchaseContext(null, $order->getCustomer()));
        $order->setOrderStatus($this->statuses->find(OrderStatus::PENDING));
        $this->em->flush();

        try {
            $payment = $this->openPayment($order, $amount);
        } catch (ApiException $e) {
            $this->purchaseFlow->rollback($order, new PurchaseContext(null, $order->getCustomer()));
            $order->setOrderStatus($this->statuses->find(OrderStatus::PROCESSING));
            $this->em->flush();
            log_error('[MinaPay] payment could not be created', ['order' => $order->getId(), 'status' => $e->getCode()]);
            throw new ShoppingException('決済を開始できませんでした。時間をおいてもう一度お試しください。（'.$e->getMessage().'）');
        }

        $dispatcher = new PaymentDispatcher();
        $dispatcher->setResponse(new RedirectResponse($payment['checkout_url']));

        return $dispatcher;
    }

    /** The order's payment while it still accepts money for the same amount; otherwise a new one. */
    private function openPayment(Order $order, int $amount): array
    {
        $link = $this->links->findOneBy(['order_id' => $order->getId()]);
        if ($link) {
            try {
                $p = $this->api->request('GET', '/v1/payments/'.rawurlencode($link->getPaymentId()));
                if (in_array($p['status'], self::OPEN, true) && (int) $p['amount_jpy'] === $amount && ! empty($p['checkout_url'])) {
                    return $p;
                }
            } catch (ApiException $e) {
                if ($e->getCode() !== 404) {
                    throw $e;
                }
            }
            $link->setAttempt($link->getAttempt() + 1);
        } else {
            $link = (new MinaPayPayment())->setOrderId($order->getId());
            $this->em->persist($link);
        }
        $shop = (string) $this->baseInfo->get()->getShopName();
        $p = $this->api->request('POST', '/v1/payments', [
            'amount_jpy' => $amount,
            'order_id' => (string) $order->getOrderNo(),
            'description' => trim($shop.' 注文 #'.$order->getOrderNo()),
            'customer_email' => $order->getEmail() ?: null,
            'success_url' => $this->urls->generate('minapay_return', ['order' => $order->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            'cancel_url' => $this->urls->generate('minapay_cancel', ['order' => $order->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            'metadata' => ['eccube_order_id' => (string) $order->getId(), 'source' => 'eccube'],
        ], 'eccube-'.$order->getId().'-'.$amount.'-'.$link->getAttempt());
        $link->setPaymentId($p['id'])->setCheckoutUrl($p['checkout_url'])->setStatus(null);
        $this->em->flush();

        return $p;
    }

    public function checkout()
    {
        // Not reached: apply() hands the customer to the payment page.
        return (new PaymentResult())->setSuccess(true);
    }

    public function setFormType(FormInterface $form)
    {
        return $this;
    }

    public function setOrder(Order $Order)
    {
        $this->Order = $Order;

        return $this;
    }
}
