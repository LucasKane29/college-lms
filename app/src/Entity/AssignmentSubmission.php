<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'assignment_submissions')]
#[ORM\UniqueConstraint(name: 'UNIQ_ASSIGNMENT_STUDENT', columns: ['assignment_id', 'student_id'])]
class AssignmentSubmission
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Assignment $assignment;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $student;
    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 100000)]
    private ?string $content = null;
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $storageName = null;
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $originalName = null;
    #[ORM\Column]
    private \DateTimeImmutable $submittedAt;
    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1, max: 12)]
    private ?int $grade = null;
    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 10000)]
    private ?string $feedback = null;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reviewedAt = null;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $reviewer = null;
    public function __construct(Assignment $assignment, User $student) { $this->assignment = $assignment; $this->student = $student; $this->submittedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC')); }
    public function getId(): ?int { return $this->id; }
    public function getAssignment(): Assignment { return $this->assignment; }
    public function getStudent(): User { return $this->student; }
    public function getContent(): ?string { return $this->content; }
    public function setContent(?string $content): static { $this->content = $content; return $this; }
    public function getStorageName(): ?string { return $this->storageName; }
    public function setStorageName(?string $name): static { $this->storageName = $name; return $this; }
    public function getOriginalName(): ?string { return $this->originalName; }
    public function setOriginalName(?string $name): static { $this->originalName = $name; return $this; }
    public function getSubmittedAt(): \DateTimeImmutable { return $this->submittedAt; }
    public function getGrade(): ?int { return $this->grade; }
    public function setGrade(?int $grade): static { $this->grade = $grade; return $this; }
    public function getFeedback(): ?string { return $this->feedback; }
    public function setFeedback(?string $feedback): static { $this->feedback = $feedback; return $this; }
    public function getReviewedAt(): ?\DateTimeImmutable { return $this->reviewedAt; }
    public function getReviewer(): ?User { return $this->reviewer; }
    public function review(User $reviewer): void { $this->reviewer = $reviewer; $this->reviewedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC')); }
}
