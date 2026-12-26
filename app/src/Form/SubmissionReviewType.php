<?php

namespace App\Form;

use App\Entity\AssignmentSubmission;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{IntegerType, TextareaType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class SubmissionReviewType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $maximum = $builder->getData()->getStudent()->getStudentGroup()?->getGradingScale() ?? 12;
        $builder->add('grade', IntegerType::class, ['label' => 'Оцінка', 'constraints' => [new Assert\NotNull(), new Assert\Range(min: 1, max: $maximum)], 'attr' => ['min' => 1, 'max' => $maximum]])
            ->add('feedback', TextareaType::class, ['label' => 'Коментар викладача', 'required' => false, 'attr' => ['rows' => 3, 'maxlength' => 10000]]);
    }
    public function configureOptions(OptionsResolver $resolver): void { $resolver->setDefaults(['data_class' => AssignmentSubmission::class]); }
}
