<?php

namespace Plugin\MinaPay\Repository;

use Doctrine\Persistence\ManagerRegistry;
use Eccube\Repository\AbstractRepository;
use Plugin\MinaPay\Entity\Config;

class ConfigRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Config::class);
    }

    /** The settings row (created on first use). */
    public function get(): Config
    {
        $c = $this->findOneBy([], ['id' => 'ASC']);
        if (! $c) {
            $c = new Config();
            $this->getEntityManager()->persist($c);
            $this->getEntityManager()->flush();
        }

        return $c;
    }
}
