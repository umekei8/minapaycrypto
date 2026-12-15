<?php

namespace Plugin\MinaPay\Entity;

use Doctrine\ORM\Mapping as ORM;
use Eccube\Entity\AbstractEntity;

/**
 * Settings of the plugin (one row).
 *
 * @ORM\Table(name="plg_minapay_config")
 * @ORM\Entity(repositoryClass="Plugin\MinaPay\Repository\ConfigRepository")
 */
class Config extends AbstractEntity
{
    /**
     * @ORM\Column(name="id", type="integer", options={"unsigned":true})
     * @ORM\Id
     * @ORM\GeneratedValue(strategy="IDENTITY")
     */
    private $id;

    /** @ORM\Column(name="secret_key", type="string", length=255, nullable=true) */
    private $secret_key;

    /** @ORM\Column(name="webhook_secret", type="string", length=255, nullable=true) */
    private $webhook_secret;

    /** @ORM\Column(name="environment", type="string", length=16, options={"default":"production"}) */
    private $environment = 'production';

    public function getId()
    {
        return $this->id;
    }

    public function getSecretKey()
    {
        return $this->secret_key;
    }

    public function setSecretKey($v)
    {
        $this->secret_key = $v;

        return $this;
    }

    public function getWebhookSecret()
    {
        return $this->webhook_secret;
    }

    public function setWebhookSecret($v)
    {
        $this->webhook_secret = $v;

        return $this;
    }

    public function getEnvironment()
    {
        return $this->environment;
    }

    public function setEnvironment($v)
    {
        $this->environment = $v;

        return $this;
    }
}
