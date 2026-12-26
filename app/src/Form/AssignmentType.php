<?php

namespace App\Form;

use App\Entity\Assignment;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{DateTimeType, TextareaType, TextType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class AssignmentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('title', TextType::class, ['label' => 'Назва завдання', 'empty_data' => '', 'attr' => ['maxlength' => 255]])
            ->add('description', TextareaType::class, ['label' => 'Опис / інструкція для студентів', 'required' => false, 'empty_data' => '', 'attr' => ['rows' => 4, 'maxlength' => 10000]])
            ->add('deadline', DateTimeType::class, ['label' => 'Дедлайн здачі', 'widget' => 'single_text', 'input' => 'datetime_immutable', 'view_timezone' => 'Europe/Kyiv', 'model_timezone' => 'UTC']);
        if ($builder->getData()->getKind() === 'file') $builder->add('allowedFormats', TextType::class, ['label' => 'Дозволені формати файлів', 'empty_data' => '', 'attr' => ['placeholder' => 'pdf, docx, zip', 'maxlength' => 255]]);
    }
    public function configureOptions(OptionsResolver $resolver): void { $resolver->setDefaults(['data_class' => Assignment::class, 'csrf_token_id' => 'assignment']); }
}
