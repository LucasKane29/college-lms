<?php

namespace App\Form;

use App\Entity\Discipline;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{CollectionType, TextType, UrlType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CourseResourceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['resource'] === 'video') $builder->add('videoConferenceUrl', UrlType::class, ['label' => 'Посилання на відеоконференцію', 'required' => false, 'default_protocol' => null]);
        else $builder->add('literature', CollectionType::class, ['entry_type' => LiteratureItemType::class, 'label' => false, 'allow_add' => true, 'allow_delete' => true, 'by_reference' => false]);
    }
    public function configureOptions(OptionsResolver $resolver): void { $resolver->setDefaults(['data_class' => Discipline::class]); $resolver->setRequired('resource'); $resolver->setAllowedValues('resource', ['video', 'literature']); }
}
