<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{TextType, UrlType};
use Symfony\Component\Form\FormBuilderInterface;

final class LiteratureItemType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('title', TextType::class, ['label' => 'Назва', 'empty_data' => '', 'attr' => ['maxlength' => 255]])
            ->add('url', UrlType::class, ['label' => 'Посилання', 'empty_data' => '', 'default_protocol' => null, 'attr' => ['maxlength' => 2048]]);
    }
}
