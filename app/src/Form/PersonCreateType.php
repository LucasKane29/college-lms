<?php

namespace App\Form;

use App\Entity\Group;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class PersonCreateType extends AbstractType
{
    public function getParent(): string { return PersonDetailsType::class; }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('plainPassword', PasswordType::class, [
            'label' => 'Початковий пароль', 'mapped' => false,
            'attr' => ['autocomplete' => 'new-password', 'minlength' => 8, 'maxlength' => 72],
            'constraints' => [new Assert\NotBlank(), new Assert\Length(min: 8, max: 72)],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class, 'student' => false, 'csrf_token_id' => 'create_person']);
        $resolver->setAllowedTypes('student', 'bool');
    }
}
