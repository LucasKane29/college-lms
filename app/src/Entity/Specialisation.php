<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'specialisations')]
#[ORM\UniqueConstraint(name: 'UNIQ_SPECIALISATION_NAME', columns: ['name'])]
#[UniqueEntity(fields: ['name'], message: 'Спеціалізація з такою назвою вже існує.')]
class Specialisation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank(message: 'Вкажіть назву спеціалізації.')]
    #[Assert\Length(max: 160, maxMessage: 'Назва має містити до {{ limit }} символів.')]
    private string $name = '';

    /** @var Collection<int, Group> */
    #[ORM\OneToMany(mappedBy: 'specialisation', targetEntity: Group::class, fetch: 'EXTRA_LAZY')]
    private Collection $groups;

    public function __construct() { $this->groups = new ArrayCollection(); }
    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = trim($name); return $this; }
    /** @return Collection<int, Group> */
    public function getGroups(): Collection { return $this->groups; }
    public function addGroup(Group $group): static
    {
        if (!$this->groups->contains($group)) $this->groups->add($group);
        if ($group->getSpecialisation() !== $this) $group->setSpecialisation($this);
        return $this;
    }
    public function removeGroup(Group $group): static
    {
        $this->groups->removeElement($group);
        if ($group->getSpecialisation() === $this) $group->setSpecialisation(null);
        return $this;
    }
}
