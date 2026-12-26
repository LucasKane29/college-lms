<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'module_marks')]
#[ORM\UniqueConstraint(name: 'UNIQ_MODULE_MARK_STUDENT', columns: ['module_id', 'student_id'])]
final class ModuleMark
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private GradeModule $module;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $student;
    #[ORM\Column]
    private int $grade;
    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(GradeModule $module, User $student, int $grade)
    {
        $this->module = $module;
        $this->student = $student;
        $this->setGrade($grade);
    }

    public function getId(): ?int { return $this->id; }
    public function getModule(): GradeModule { return $this->module; }
    public function getStudent(): User { return $this->student; }
    public function getGrade(): int { return $this->grade; }
    public function setGrade(int $grade): void
    {
        if ($grade < 1 || $grade > 12) throw new \InvalidArgumentException('Оцінка має бути від 1 до 12.');
        $this->grade = $grade;
        $this->updatedAt = new \DateTimeImmutable();
    }
}
