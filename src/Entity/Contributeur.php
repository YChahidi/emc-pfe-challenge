<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ContributeurRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ContributeurRepository::class)]
#[ORM\Index(name: 'idx_contributeur_nom', columns: ['nom'])]
class Contributeur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    private string $nom;

    /** Nullable : pseudonymes, collectifs, studios (« Hergé », « Studio Ghibli »). */
    #[ORM\Column(length: 150, nullable: true)]
    #[Assert\Length(max: 150)]
    private ?string $prenom = null;

    /** @var Collection<int, Contribution> */
    #[ORM\OneToMany(targetEntity: Contribution::class, mappedBy: 'contributeur')]
    private Collection $contributions;

    public function __construct(string $nom, ?string $prenom = null)
    {
        $this->nom = $nom;
        $this->prenom = $prenom;
        $this->contributions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(?string $prenom): static
    {
        $this->prenom = $prenom;

        return $this;
    }

    public function getNomComplet(): string
    {
        return null === $this->prenom || '' === $this->prenom
            ? $this->nom
            : $this->prenom.' '.$this->nom;
    }

    /** @return Collection<int, Contribution> */
    public function getContributions(): Collection
    {
        return $this->contributions;
    }

    public function __toString(): string
    {
        return $this->getNomComplet();
    }
}
