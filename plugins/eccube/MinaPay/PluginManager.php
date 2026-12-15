<?php

namespace Plugin\MinaPay;

use Doctrine\ORM\EntityManagerInterface;
use Eccube\Entity\Delivery;
use Eccube\Entity\Payment;
use Eccube\Entity\PaymentOption;
use Eccube\Plugin\AbstractPluginManager;
use Plugin\MinaPay\Service\Method\MinaPayCrypto;

/** Container parameters are untyped so the same file loads on EC-CUBE 4.2 (Symfony container) and 4.3 (PSR container). */
class PluginManager extends AbstractPluginManager
{
    public function enable(array $meta, $container)
    {
        /** @var EntityManagerInterface $em */
        $em = $container->get('doctrine.orm.entity_manager');
        $payment = $em->getRepository(Payment::class)->findOneBy(['method_class' => MinaPayCrypto::class]);
        if (! $payment) {
            $last = $em->getRepository(Payment::class)->findOneBy([], ['sort_no' => 'DESC']);
            $payment = (new Payment())
                ->setMethod('暗号資産（みなペイ Crypto）')
                ->setMethodClass(MinaPayCrypto::class)
                ->setCharge(0)
                ->setRuleMin(1)
                ->setRuleMax(10000000)
                ->setVisible(true)
                ->setSortNo($last ? $last->getSortNo() + 1 : 1);
            $em->persist($payment);
            $em->flush();
            // Usable with every delivery method; the shop can narrow it in 配送方法設定.
            foreach ($em->getRepository(Delivery::class)->findAll() as $delivery) {
                $option = (new PaymentOption())->setPayment($payment)->setPaymentId($payment->getId())
                    ->setDelivery($delivery)->setDeliveryId($delivery->getId());
                $em->persist($option);
            }
        }
        $payment->setVisible(true);
        $em->flush();
    }

    public function disable(array $meta, $container)
    {
        $em = $container->get('doctrine.orm.entity_manager');
        $payment = $em->getRepository(Payment::class)->findOneBy(['method_class' => MinaPayCrypto::class]);
        if ($payment) {
            $payment->setVisible(false);
            $em->flush();
        }
    }
}
