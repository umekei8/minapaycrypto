<?php

namespace Plugin\MinaPay\Entity;

use Doctrine\ORM\Mapping as ORM;
use Eccube\Entity\AbstractEntity;

/**
 * The MinaPay Crypto payment of an EC-CUBE order (one order, one current payment).
 *
 * @ORM\Table(name="plg_minapay_payment", uniqueConstraints={@ORM\UniqueConstraint(name="plg_minapay_payment_order", columns={"order_id"})},
 *     indexes={@ORM\Index(name="plg_minapay_payment_pid", columns={"payment_id"})})
 * @ORM\Entity(repositoryClass="Plugin\MinaPay\Repository\MinaPayPaymentRepository")
 */
class MinaPayPayment extends AbstractEntity
{
    /**
     * @ORM\Column(name="id", type="integer", options={"unsigned":true})
     * @ORM\Id
     * @ORM\GeneratedValue(strategy="IDENTITY")
     */
    private $id;

    /** @ORM\Column(name="order_id", type="integer", options={"unsigned":true}) */
    private $order_id;

    /** @ORM\Column(name="payment_id", type="string", length=64) */
    private $payment_id;

    /**
     * Last payment status applied to the order.
     *
     * @ORM\Column(name="status", type="string", length=32, nullable=true)
     */
    private $status;

    /** @ORM\Column(name="attempt", type="integer", options={"default":0}) */
    private $attempt = 0;

    /** @ORM\Column(name="checkout_url", type="string", length=255, nullable=true) */
    private $checkout_url;

    public function getId()
    {
        return $this->id;
    }

    public function getOrderId()
    {
        return $this->order_id;
    }

    public function setOrderId($v)
    {
        $this->order_id = $v;

        return $this;
    }

    public function getPaymentId()
    {
        return $this->payment_id;
    }

    public function setPaymentId($v)
    {
        $this->payment_id = $v;

        return $this;
    }

    public function getStatus()
    {
        return $this->status;
    }

    public function setStatus($v)
    {
        $this->status = $v;

        return $this;
    }

    public function getAttempt()
    {
        return (int) $this->attempt;
    }

    public function setAttempt($v)
    {
        $this->attempt = $v;

        return $this;
    }

    public function getCheckoutUrl()
    {
        return $this->checkout_url;
    }

    public function setCheckoutUrl($v)
    {
        $this->checkout_url = $v;

        return $this;
    }
}
