<?php

namespace Plugin\MinaPay\Repository;

use Doctrine\Persistence\ManagerRegistry;
use Eccube\Repository\AbstractRepository;
use Plugin\MinaPay\Entity\MinaPayPayment;

class MinaPayPaymentRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MinaPayPayment::class);
    }
}
