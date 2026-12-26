<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'schedule')]
#[ORM\UniqueConstraint(name: 'UNIQ_SCHEDULE_SLOT', columns: ['lesson_date', 'group_id', 'pair_id'])]
#[ORM\Index(name: 'IDX_SCHEDULE_TOPIC', columns: ['topic_id'])]
class Schedule
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull]
    private \DateTimeImmutable $lessonDate;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Group $group;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Pair $pair;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Discipline $discipline = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?LessonTopic $topic = null;

    #[ORM\Column(length: 30, options: ['default' => 'Лекція'])]
    #[Assert\Choice(choices: ['Лекція', 'Практика', 'Лабораторна'])]
    private string $kind = 'Лекція';
    #[ORM\Column(length: 80, options: ['default' => ''])]
    #[Assert\Length(max: 80)]
    private string $room = '';

    public function getKind(): string { return $this->kind; }
    public function setKind(string $kind): static { $this->kind = $kind; return $this; }
    public function getRoom(): string { return $this->room; }
    public function setRoom(string $room): static { $this->room = trim($room); return $this; }

    public function getTopic(): ?LessonTopic { return $this->topic; }
    public function setTopic(?LessonTopic $topic): static
    {
        $this->topic = $topic;
        $topic?->publish();

        return $this;
    }

    public function getId(): ?int { return $this->id; }
    public function getLessonDate(): \DateTimeImmutable { return $this->lessonDate; }
    public function setLessonDate(\DateTimeImmutable $date): static { $this->lessonDate = $date->setTime(0, 0); return $this; }
    public function getGroup(): Group { return $this->group; }
    public function setGroup(Group $group): static { $this->group = $group; return $this; }
    public function getPair(): Pair { return $this->pair; }
    public function setPair(Pair $pair): static { $this->pair = $pair; return $this; }
    public function getDiscipline(): ?Discipline { return $this->discipline; }
    public function setDiscipline(?Discipline $discipline): static { $this->discipline = $discipline; return $this; }
}
