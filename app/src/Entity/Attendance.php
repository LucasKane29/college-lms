<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'attendance')]
#[ORM\UniqueConstraint(name: 'UNIQ_ATTENDANCE_LESSON_STUDENT', columns: ['lesson_id', 'student_id'])]
final class Attendance
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private LessonTopic $lesson;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $student;
    #[ORM\Column]
    private bool $present;
    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(LessonTopic $lesson, User $student, bool $present)
    {
        $this->lesson = $lesson;
        $this->student = $student;
        $this->setPresent($present);
    }

    public function getId(): ?int { return $this->id; }
    public function getLesson(): LessonTopic { return $this->lesson; }
    public function getStudent(): User { return $this->student; }
    public function isPresent(): bool { return $this->present; }
    public function setPresent(bool $present): void { $this->present = $present; $this->updatedAt = new \DateTimeImmutable(); }
}
