<?php

namespace Plugin\MinaPay\Controller\Admin;

use Eccube\Controller\AbstractController;
use Plugin\MinaPay\Form\Type\Admin\ConfigType;
use Plugin\MinaPay\Repository\ConfigRepository;
use Plugin\MinaPay\Service\Api;
use Plugin\MinaPay\Service\ApiException;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Template;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

class ConfigController extends AbstractController
{
    private ConfigRepository $configs;

    private Api $api;

    public function __construct(ConfigRepository $configs, Api $api)
    {
        $this->configs = $configs;
        $this->api = $api;
    }

    /**
     * @Route("/%eccube_admin_route%/minapay/config", name="minapay_admin_config")
     * @Template("@MinaPay/admin/config.twig")
     */
    public function index(Request $request)
    {
        $config = $this->configs->get();
        $form = $this->createForm(ConfigType::class, $config);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addSuccess('設定を保存しました。', 'admin');
            if ($config->getSecretKey()) {
                try {
                    $a = $this->api->request('GET', '/v1/account');
                    $this->addSuccess(sprintf('みなペイ Crypto に接続しました：%s（%s、受付通貨 %s）', $a['store_name'], $a['livemode'] ? '本番' : 'テスト',
                        $a['currencies'] ? implode('・', $a['currencies']) : 'なし'), 'admin');
                } catch (ApiException $e) {
                    $this->addError('みなペイ Crypto に接続できませんでした：'.$e->getMessage(), 'admin');
                }
            }

            return $this->redirectToRoute('minapay_admin_config');
        }

        return ['form' => $form->createView(), 'webhook_url' => $this->generateUrl('minapay_webhook', [], 0)];
    }
}
