<?php

namespace App\Form;

use App\Entity\Group;
use App\Entity\Specialisation;
use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class GroupType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, [
            'label' => 'Назва групи', 'empty_data' => '',
            'attr' => ['maxlength' => 100, 'placeholder' => 'Наприклад, КН-21'],
        ])
            ->add('year', ChoiceType::class, [
                'label' => 'Курс', 'placeholder' => 'Оберіть курс',
                'choices' => ['1 курс' => 1, '2 курс' => 2, '3 курс' => 3, '4 курс' => 4],
            ])
            ->add('specialisation', EntityType::class, [
                'class' => Specialisation::class, 'choice_label' => 'name',
                'label' => 'Спеціалізація', 'placeholder' => 'Оберіть спеціалізацію',
                'query_builder' => static fn ($repository) => $repository->createQueryBuilder('s')->orderBy('s.name', 'ASC'),
            ])
            ->add('gradingScale', ChoiceType::class, [
                'label' => 'Система оцінювання',
                'empty_data' => '12',
                'choices' => ['12-бальна система' => 12, '5-бальна система' => 5],
            ]);
        $curatorOptions = [
            'class' => User::class, 'choice_label' => 'fullName', 'label' => 'Куратор групи',
            'required' => false, 'placeholder' => 'Без куратора',
        ];
        if ($options['manage_curator']) {
            $curatorOptions['query_builder'] = static fn (UserRepository $users) => $users->createQueryBuilder('u')
                ->where("u.roles LIKE :teacher ESCAPE '!' OR u.roles LIKE :curator ESCAPE '!' OR u.roles LIKE :admin ESCAPE '!'")
                ->setParameter('teacher', '%"ROLE!_TEACHER"%')->setParameter('curator', '%"ROLE!_CURATOR"%')->setParameter('admin', '%"ROLE!_ADMIN"%')
                ->orderBy('u.fullName', 'ASC');
        } else {
            $curatorOptions += ['choices' => [$options['actor']], 'disabled' => true];
        }
        $builder->add('curator', EntityType::class, $curatorOptions);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Group::class, 'csrf_token_id' => 'create_group', 'manage_curator' => false,
            'validation_groups' => ['Default', 'group_details']]);
        $resolver->setRequired('actor');
        $resolver->setAllowedTypes('actor', User::class);
        $resolver->setAllowedTypes('manage_curator', 'bool');
    }
}
