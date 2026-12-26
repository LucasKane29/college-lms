<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('fullName', TextType::class, ['label' => 'Ім’я та прізвище', 'empty_data' => '', 'attr' => ['autocomplete' => 'name', 'maxlength' => 100]])
            ->add('phoneNumber', PhoneNumberType::class, ['required' => false])
            ->add('birthDate', LocalizedDateType::class, [
                'label' => 'Дата народження', 'required' => false,
                'widget' => 'single_text', 'input' => 'datetime_immutable',
                'attr' => ['lang' => 'uk', 'max' => (new \DateTimeImmutable('today'))->format('Y-m-d')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class, 'csrf_token_id' => 'profile']);
    }
}
