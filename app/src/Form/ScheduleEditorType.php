<?php

namespace App\Form;

use App\Entity\Discipline;
use App\Entity\Group;
use App\Entity\Schedule;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ScheduleEditorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('discipline', EntityType::class, ['class' => Discipline::class, 'choice_label' => 'name', 'label' => 'Дисципліна', 'placeholder' => 'Оберіть дисципліну',
            'choice_attr' => static fn (Discipline $discipline) => ['data-groups' => implode(',', $discipline->getGroups()->map(static fn (Group $group) => $group->getId())->toArray()), 'data-teachers' => $discipline->getTeacherNames()],
            'attr' => ['data-dependent-select-target' => 'source', 'data-action' => 'change->dependent-select#update']])
            ->add('group', EntityType::class, ['class' => Group::class, 'choice_label' => 'name', 'label' => 'Група', 'placeholder' => 'Оберіть групу', 'attr' => ['data-dependent-select-target' => 'destination']])
            ->add('kind', ChoiceType::class, ['label' => 'Тип заняття', 'choices' => ['Лекція' => 'Лекція', 'Практика' => 'Практика', 'Лабораторна' => 'Лабораторна']])
            ->add('room', TextType::class, ['label' => 'Аудиторія', 'required' => false, 'empty_data' => '', 'attr' => ['maxlength' => 80]]);
    }

    public function configureOptions(OptionsResolver $resolver): void { $resolver->setDefaults(['data_class' => Schedule::class, 'csrf_token_id' => 'schedule_editor_form']); }
}
