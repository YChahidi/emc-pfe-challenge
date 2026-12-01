<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TypeOeuvre;
use App\Repository\OeuvreRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: OeuvreRepository::class)]
#[ORM\Index(name: 'idx_oeuvre_titre', columns: ['titre'])]
class Oeuvre
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $titre;

    #[ORM\Column(length: 20, enumType: TypeOeuvre::class)]
    private TypeOeuvre $type;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $resume = null;

    /** @var Collection<int, Edition> */
    #[ORM\OneToMany(targetEntity: Edition::class, mappedBy: 'oeuvre', cascade: ['persist'])]
    private Collection $editions;

    public function __construct(string $titre, TypeOeuvre $type)
    {
        $this->titre = $titre;
        $this->type = $type;
        $this->editions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): static
    {
        $this->titre = $titre;

        return $this;
    }

    public function getType(): TypeOeuvre
    {
        return $this->type;
    }

    public function setType(TypeOeuvre $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getResume(): ?string
    {
        return $this->resume;
    }

    public function setResume(?string $resume): static
    {
        $this->resume = $resume;

        return $this;
    }

    /** @return Collection<int, Edition> */
    public function getEditions(): Collection
    {
        return $this->editions;
    }

    /**
     * Appelée par le constructeur d'Edition : une édition appartient
     * toujours à une œuvre, on ne la retire donc jamais d'ici.
     *
     * @internal
     */
    public function ajouterEdition(Edition $edition): void
    {
        if (!$this->editions->contains($edition)) {
            $this->editions->add($edition);
        }
    }

    public function __toString(): string
    {
        return $this->titre;
    }
}
