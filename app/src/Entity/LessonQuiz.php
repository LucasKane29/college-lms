<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'tests')]
class LessonQuiz
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private LessonTopic $lesson;
    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $title = '';
    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 10000)]
    private ?string $description = null;
    #[ORM\Column]
    private bool $published = false;
    #[ORM\Column]
    #[Assert\Range(min: 1, max: 10)]
    private int $maxAttempts = 1;
    #[ORM\Column]
    private int $revision = 1;
    #[ORM\Version, ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $lockVersion = 1;
    #[ORM\Column(options: ['default' => 20])]
    #[Assert\Range(min: 1, max: 180)]
    private int $timeLimitMinutes = 20;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $deadline = null;
    #[ORM\Column(options: ['default' => false])]
    private bool $shuffleQuestions = false;
    #[ORM\Column(options: ['default' => false])]
    private bool $shuffleAnswers = false;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;
    /** @var Collection<int, QuizQuestion> */
    #[ORM\OneToMany(mappedBy: 'quiz', targetEntity: QuizQuestion::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    #[Assert\Count(min: 1, max: 50)]
    #[Assert\Valid]
    private Collection $questions;

    public function __construct() { $this->questions = new ArrayCollection(); $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC')); }
    public function getTimeLimitMinutes(): int { return $this->timeLimitMinutes; }
    public function setTimeLimitMinutes(int $minutes): static { $this->timeLimitMinutes = $minutes; return $this; }
    public function getDeadline(): ?\DateTimeImmutable { return $this->deadline; }
    public function setDeadline(?\DateTimeImmutable $deadline): static { $this->deadline = $deadline; return $this; }
    public function isShuffleQuestions(): bool { return $this->shuffleQuestions; }
    public function setShuffleQuestions(bool $shuffle): static { $this->shuffleQuestions = $shuffle; return $this; }
    public function isShuffleAnswers(): bool { return $this->shuffleAnswers; }
    public function setShuffleAnswers(bool $shuffle): static { $this->shuffleAnswers = $shuffle; return $this; }
    public function getCreatedAt(): ?\DateTimeImmutable { return $this->createdAt; }
    public function getId(): ?int { return $this->id; }
    public function getLesson(): LessonTopic { return $this->lesson; }
    public function setLesson(LessonTopic $lesson): static { $this->lesson = $lesson; return $this; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): static { $this->title = trim($title); return $this; }
    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static { $this->description = $description; return $this; }
    public function isPublished(): bool { return $this->published; }
    public function setPublished(bool $published): static { $this->published = $published; return $this; }
    public function getMaxAttempts(): int { return $this->maxAttempts; }
    public function setMaxAttempts(int $max): static { $this->maxAttempts = $max; return $this; }
    public function getRevision(): int { return $this->revision; }
    public function revise(): void { ++$this->revision; }
    /** @return Collection<int, QuizQuestion> */
    public function getQuestions(): Collection { return $this->questions; }
    public function addQuestion(QuizQuestion $question): static { if (!$this->questions->contains($question)) { $this->questions->add($question); $question->setQuiz($this); } return $this; }
    public function removeQuestion(QuizQuestion $question): static { $this->questions->removeElement($question); return $this; }
}
