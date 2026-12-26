<?php

namespace App\Entity;

use App\Repository\GroupRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: GroupRepository::class)]
#[ORM\Table(name: '`groups`')]
#[ORM\Index(name: 'IDX_GROUP_CURATOR', columns: ['curator_id'])]
#[ORM\Index(name: 'IDX_GROUP_SPECIALISATION', columns: ['specialisation_id'])]
class Group
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Вкажіть назву групи.')]
    #[Assert\Length(max: 100, maxMessage: 'Назва групи має містити до {{ limit }} символів.')]
    private string $name = '';

    #[ORM\ManyToOne(inversedBy: 'groups')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'Оберіть спеціалізацію.', groups: ['group_details'])]
    private ?Specialisation $specialisation = null;

    #[ORM\Column(nullable: true)]
    #[Assert\NotNull(message: 'Оберіть курс.', groups: ['group_details'])]
    #[Assert\Range(min: 1, max: 4, notInRangeMessage: 'Курс має бути від 1 до 4.')]
    private ?int $year = null;

    #[ORM\Column(options: ['default' => 12])]
    #[Assert\Choice(choices: [5, 12], message: 'Оберіть 12-бальну або 5-бальну систему оцінювання.')]
    private int $gradingScale = 12;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?User $curator = null;

    /** @var Collection<int, User> */
    #[ORM\OneToMany(mappedBy: 'studentGroup', targetEntity: User::class, fetch: 'EXTRA_LAZY')]
    private Collection $students;

    /** @var Collection<int, Discipline> */
    #[ORM\ManyToMany(targetEntity: Discipline::class, mappedBy: 'groups', fetch: 'EXTRA_LAZY')]
    private Collection $disciplines;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->students = new ArrayCollection();
        $this->disciplines = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = trim($name);

        return $this;
    }

    public function getCurator(): ?User
    {
        return $this->curator;
    }

    public function setCurator(?User $curator): static
    {
        $this->curator = $curator;

        return $this;
    }

    public function getSpecialisation(): ?Specialisation { return $this->specialisation; }
    public function setSpecialisation(?Specialisation $specialisation): static
    {
        if ($this->specialisation === $specialisation) return $this;
        $previous = $this->specialisation;
        $this->specialisation = $specialisation;
        $previous?->removeGroup($this);
        $specialisation?->addGroup($this);
        return $this;
    }
    public function getYear(): ?int { return $this->year; }
    public function setYear(?int $year): static { $this->year = $year; return $this; }
    public function getGradingScale(): int { return $this->gradingScale; }
    public function setGradingScale(int $gradingScale): static { $this->gradingScale = $gradingScale; return $this; }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return Collection<int, User> */
    public function getStudents(): Collection
    {
        return $this->students;
    }

    public function addStudent(User $student): static
    {
        $student->setStudentGroup($this);

        return $this;
    }

    /** @return Collection<int, Discipline> */
    public function getDisciplines(): Collection
    {
        return $this->disciplines;
    }

    public function addDiscipline(Discipline $discipline): static
    {
        if (!$this->disciplines->contains($discipline)) {
            $this->disciplines->add($discipline);
            $discipline->addGroup($this);
        }

        return $this;
    }

    public function removeDiscipline(Discipline $discipline): static
    {
        if ($this->disciplines->removeElement($discipline)) {
            $discipline->removeGroup($this);
        }

        return $this;
    }

    public function removeStudent(User $student): static
    {
        if ($student->getStudentGroup() === $this) {
            $student->setStudentGroup(null);
        }

        return $this;
    }
}
