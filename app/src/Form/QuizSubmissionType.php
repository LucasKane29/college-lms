<?php

namespace App\Form;

use App\Entity\LessonQuiz;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class QuizSubmissionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $quiz = $options['quiz'];
        $builder->add('revision', HiddenType::class, ['data' => (string) $quiz->getRevision()]);
        $builder->add('attempt', HiddenType::class, ['data' => (string) $options['attempt']]);
        $questions = $quiz->getQuestions()->toArray();
        if ($quiz->isShuffleQuestions()) shuffle($questions);
        foreach ($questions as $question) {
            $choices = [];
            $answers = $question->getAnswers()->toArray();
            if ($quiz->isShuffleAnswers()) shuffle($answers);
            foreach (array_values($answers) as $index => $answer) {
                $choices[($index + 1).'. '.$answer->getText()] = (string) $answer->getId();
            }
            $multiple = $question->getKind() === 'multiple';
            $builder->add('q_'.$question->getId(), ChoiceType::class, ['label' => $question->getText().' ('.$question->getPoints().' б.)',
                'choices' => $choices, 'expanded' => true, 'multiple' => $multiple, 'required' => false, 'placeholder' => false,
                'help' => $multiple ? 'Оберіть усі правильні відповіді.' : 'Оберіть одну відповідь.',
            ]);
        }
    }
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'quiz_submission']);
        $resolver->setRequired(['quiz', 'attempt']);
        $resolver->setAllowedTypes('quiz', LessonQuiz::class);
        $resolver->setAllowedTypes('attempt', 'int');
    }
}
