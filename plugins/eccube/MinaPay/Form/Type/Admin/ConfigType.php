<?php

namespace Plugin\MinaPay\Form\Type\Admin;

use Plugin\MinaPay\Entity\Config;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class ConfigType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder
            ->add('environment', ChoiceType::class, ['choices' => ['本番（api.minapay-crypto.com）' => 'production', 'ステージング（テスト用）' => 'staging']])
            ->add('secret_key', PasswordType::class, ['required' => false, 'always_empty' => false,
                'constraints' => [new Assert\Regex(['pattern' => '/^sk_(live|test)_/', 'message' => 'sk_live_ または sk_test_ で始まるキーを入力してください。'])]])
            ->add('webhook_secret', PasswordType::class, ['required' => false, 'always_empty' => false,
                'constraints' => [new Assert\Regex(['pattern' => '/^whsec_/', 'message' => 'whsec_ で始まる署名鍵を入力してください。'])]]);
    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults(['data_class' => Config::class]);
    }
}
