<?php

namespace App\Form;

use App\Entity\Group;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class PersonDetailsType extends AbstractType
{
    public function getParent(): string { return UserEditType::class; }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['student']) {
            $builder->get('birthDate')->setRequired(true);
            $builder->add('photo', FileType::class, [
                'label' => 'Файл із фото студента', 'mapped' => false, 'required' => false,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp', 'class' => 'sr-only', 'data-photo-target' => 'file', 'data-action' => 'change->photo#preview'],
                'constraints' => [new Assert\Image(maxSize: '4M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'], mimeTypesMessage: 'Дозволені формати: JPG, PNG або WebP.')],
            ])->add('removePhoto', CheckboxType::class, ['label' => 'Прибрати фото', 'mapped' => false, 'required' => false,
                'attr' => ['class' => 'sr-only', 'data-photo-target' => 'remove']])
                ->add('studentGroup', EntityType::class, [
                    'class' => Group::class, 'choice_label' => static fn (Group $group) => $group->getName().($group->getYear() ? ' · '.$group->getYear().' курс' : ''),
                    'label' => 'Група', 'mapped' => false, 'required' => true, 'placeholder' => 'Оберіть групу',
                    'constraints' => [new Assert\NotNull(message: 'Оберіть групу.')],
                    'data' => $builder->getData()?->getStudentGroup(),
                ]);
        } else {
            $builder->remove('birthDate')->remove('phoneNumber');
            $builder->add('position', TextType::class, ['label' => 'Посада', 'empty_data' => '', 'attr' => ['maxlength' => 120, 'placeholder' => 'Викладач першої категорії']])
                ->add('department', TextType::class, ['label' => 'Циклова комісія', 'empty_data' => '', 'attr' => ['maxlength' => 160, 'placeholder' => 'Циклова комісія комп’ютерних наук']]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class, 'student' => false,
            'validation_groups' => static fn ($form) => $form->getConfig()->getOption('student') ? ['Default', 'student_details'] : ['Default', 'teacher_details']]);
        $resolver->setAllowedTypes('student', 'bool');
    }
}
