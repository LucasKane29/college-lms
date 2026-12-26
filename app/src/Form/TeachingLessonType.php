<?php

namespace App\Form;

use App\Entity\{Discipline, Group, Schedule};
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TeachingLessonType extends AbstractType
{
    public function getParent(): string { return LessonTopicType::class; }
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $discipline = $options['discipline'];
        $builder->add('schedule', EntityType::class, [
            'class' => Schedule::class, 'mapped' => false, 'label' => 'Дата проведення', 'placeholder' => 'Оберіть дату з розкладу',
            'choice_label' => static fn (Schedule $slot) => $slot->getLessonDate()->format('d.m.Y').' · '.$slot->getPair()->getRomanNumber().' пара · '.$slot->getGroup()->getName(),
            'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('s')->join('s.pair', 'p')->addSelect('p')
                ->where('s.discipline = :discipline')->andWhere('s.topic IS NULL')->andWhere('s.group IN (:groups)')
                ->setParameter('discipline', $discipline)->setParameter('groups', $discipline->getGroups()->map(static fn (Group $group) => $group->getId())->toArray() ?: [0])
                ->orderBy('s.lessonDate', 'ASC')->addOrderBy('p.number', 'ASC'),
        ])->add('kind', ChoiceType::class, ['mapped' => false, 'label' => 'Тип заняття', 'choices' => ['Лекція' => 'Лекція', 'Практика' => 'Практика', 'Лабораторна' => 'Лабораторна']]);
    }
    public function configureOptions(OptionsResolver $resolver): void { $resolver->setRequired('discipline'); $resolver->setAllowedTypes('discipline', Discipline::class); }
}
