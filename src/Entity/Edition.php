<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\RoleContribution;
use App\Repository\EditionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EditionRepository::class)]
#[UniqueEntity(fields: ['isbn'], message: 'Une édition avec cet ISBN existe déjà.')]
class Edition
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'editions')]
    #[ORM\JoinColumn(nullable: false)]
    private Oeuvre $oeuvre;

    /** ISBN-10 ou ISBN-13 normalisé (sans tirets ni espaces). Null pour les documents sans ISBN (DVD, fonds ancien). */
    #[ORM\Column(length: 13, unique: true, nullable: true)]
    #[Assert\Isbn]
    private ?string $isbn = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $editeur = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1400, max: 2100)]
    private ?int $annee = null;

    /** Code langue (ex. « fre », « eng » tel que renvoyé par Open Library). */
    #[ORM\Column(length: 10, nullable: true)]
    #[Assert\Length(max: 10)]
    private ?string $langue = null;

    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Url(requireTld: true)]
    #[Assert\Length(max: 500)]
    private ?string $couvertureUrl = null;

    /** @var Collection<int, Contribution> */
    #[ORM\OneToMany(targetEntity: Contribution::class, mappedBy: 'edition', cascade: ['persist'], orphanRemoval: true)]
    private Collection $contributions;

    /** @var Collection<int, Exemplaire> */
    #[ORM\OneToMany(targetEntity: Exemplaire::class, mappedBy: 'edition')]
    private Collection $exemplaires;

    public function __construct(Oeuvre $oeuvre)
    {
        $this->oeuvre = $oeuvre;
        $this->contributions = new ArrayCollection();
        $this->exemplaires = new ArrayCollection();
        $oeuvre->ajouterEdition($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOeuvre(): Oeuvre
    {
        return $this->oeuvre;
    }

    public function getIsbn(): ?string
    {
        return $this->isbn;
    }

    public function setIsbn(?string $isbn): static
    {
        $this->isbn = self::normaliserIsbn($isbn);

        return $this;
    }

    public static function normaliserIsbn(?string $isbn): ?string
    {
        if (null === $isbn) {
            return null;
        }

        $normalise = strtoupper((string) preg_replace('/[^0-9Xx]/', '', $isbn));

        return '' === $normalise ? null : $normalise;
    }

    public function getEditeur(): ?string
    {
        return $this->editeur;
    }

    public function setEditeur(?string $editeur): static
    {
        $this->editeur = $editeur;

        return $this;
    }

    public function getAnnee(): ?int
    {
        return $this->annee;
    }

    public function setAnnee(?int $annee): static
    {
        $this->annee = $annee;

        return $this;
    }

    public function getLangue(): ?string
    {
        return $this->langue;
    }

    public function setLangue(?string $langue): static
    {
        $this->langue = $langue;

        return $this;
    }

    public function getCouvertureUrl(): ?string
    {
        return $this->couvertureUrl;
    }

    public function setCouvertureUrl(?string $couvertureUrl): static
    {
        $this->couvertureUrl = $couvertureUrl;

        return $this;
    }

    /** @return Collection<int, Contribution> */
    public function getContributions(): Collection
    {
        return $this->contributions;
    }

    /**
     * Ajoute une contribution ; sans effet si ce contributeur a déjà ce rôle sur l'édition.
     */
    public function ajouterContributeur(Contributeur $contributeur, RoleContribution $role): static
    {
        foreach ($this->contributions as $contribution) {
            if ($contribution->getContributeur() === $contributeur && $contribution->getRole() === $role) {
                return $this;
            }
        }

        $this->contributions->add(new Contribution($this, $contributeur, $role));

        return $this;
    }

    public function retirerContribution(Contribution $contribution): static
    {
        $this->contributions->removeElement($contribution);

        return $this;
    }

    /** @return Collection<int, Exemplaire> */
    public function getExemplaires(): Collection
    {
        return $this->exemplaires;
    }

    /**
     * Appelée par le constructeur d'Exemplaire.
     *
     * @internal
     */
    public function ajouterExemplaire(Exemplaire $exemplaire): void
    {
        if (!$this->exemplaires->contains($exemplaire)) {
            $this->exemplaires->add($exemplaire);
        }
    }

    /** @return list<Contributeur> */
    public function getContributeursParRole(RoleContribution $role): array
    {
        $resultat = [];
        foreach ($this->contributions as $contribution) {
            if ($contribution->getRole() === $role) {
                $resultat[] = $contribution->getContributeur();
            }
        }

        return $resultat;
    }

    public function __toString(): string
    {
        $details = array_filter([$this->editeur, $this->annee, $this->isbn]);

        return $this->oeuvre->getTitre().([] === $details ? '' : ' ('.implode(', ', $details).')');
    }
}
