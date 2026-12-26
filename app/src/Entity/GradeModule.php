<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'modules')]
#[ORM\UniqueConstraint(name: 'UNIQ_MODULE_END', columns: ['discipline_id', 'end_lesson_id'])]
final class GradeModule
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Discipline $discipline;
    #[ORM\Column(length: 100)]
    private string $title;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private LessonTopic $startLesson;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private LessonTopic $endLesson;

    public function __construct(Discipline $discipline, string $title, LessonTopic $startLesson, LessonTopic $endLesson)
    {
        $title = trim($title);
        if ('' === $title || mb_strlen($title) > 100) throw new \InvalidArgumentException('Вкажіть назву модуля до 100 символів.');
        if ($startLesson->getDiscipline() !== $discipline || $endLesson->getDiscipline() !== $discipline || $startLesson->getId() > $endLesson->getId()) {
            throw new \InvalidArgumentException('Вкажіть послідовний діапазон занять цієї дисципліни.');
        }
        $this->discipline = $discipline;
        $this->title = $title;
        $this->startLesson = $startLesson;
        $this->endLesson = $endLesson;
    }

    public function getId(): ?int { return $this->id; }
    public function getDiscipline(): Discipline { return $this->discipline; }
    public function getTitle(): string { return $this->title; }
    public function getStartLesson(): LessonTopic { return $this->startLesson; }
    public function getEndLesson(): LessonTopic { return $this->endLesson; }
}
