<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity]
#[ORM\Table(name: 'assignments')]
class Assignment
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private LessonTopic $lesson;
    #[ORM\Column(length: 10)]
    #[Assert\Choice(choices: ['file', 'text'])]
    private string $kind = 'file';
    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Введіть назву завдання.')]
    #[Assert\Length(max: 255)]
    private string $title = '';
    #[ORM\Column(type: 'text')]
    #[Assert\Length(max: 10000)]
    private string $description = '';
    #[ORM\Column(type: 'datetime_immutable')]
    #[Assert\NotNull(message: 'Вкажіть дедлайн здачі.')]
    private ?\DateTimeImmutable $deadline = null;
    #[ORM\Column(length: 255)]
    #[Assert\Length(max: 255)]
    private string $allowedFormats = 'pdf, docx, zip';
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;
    public function __construct() { $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC')); }
    public function getId(): ?int { return $this->id; }
    public function getLesson(): LessonTopic { return $this->lesson; }
    public function setLesson(LessonTopic $lesson): static { $this->lesson = $lesson; return $this; }
    public function getKind(): string { return $this->kind; }
    public function setKind(string $kind): static { $this->kind = $kind; return $this; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): static { $this->title = trim($title); return $this; }
    public function getDescription(): string { return $this->description; }
    public function setDescription(string $text): static { $this->description = trim($text); return $this; }
    public function getDeadline(): ?\DateTimeImmutable { return $this->deadline; }
    public function setDeadline(?\DateTimeImmutable $deadline): static { $this->deadline = $deadline; return $this; }
    public function getAllowedFormats(): string { return $this->allowedFormats; }
    public function setAllowedFormats(string $formats): static { $this->allowedFormats = mb_strtolower(trim($formats)); return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    #[Assert\Callback]
    public function validateFormats(ExecutionContextInterface $context): void
    {
        if ($this->kind === 'file' && !preg_match('/^[a-z0-9]{1,10}(?:\s*,\s*[a-z0-9]{1,10})*$/D', $this->allowedFormats)) {
            $context->buildViolation('Вкажіть розширення через кому, наприклад: pdf, docx, zip.')->atPath('allowedFormats')->addViolation();
        }
    }
}
