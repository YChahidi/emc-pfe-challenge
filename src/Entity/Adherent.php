<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AdherentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: AdherentRepository::class)]
#[ORM\Index(name: 'idx_adherent_nom', columns: ['nom'])]
#[UniqueEntity(fields: ['numeroCarte'], message: 'Ce numéro de carte est déjà attribué.')]
#[UniqueEntity(fields: ['user'], message: 'Ce compte est déjà lié à un autre adhérent.', ignoreNull: true)]
class Adherent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 20)]
    private string $numeroCarte;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    private string $nom;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    private string $prenom;

    /** Dernier jour inclus de l'abonnement. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $finAbonnement;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Formule $formule;

    /** Compte en ligne facultatif (adhérent inscrit au guichet = pas de compte). Supprimer le compte ne supprime pas l'adhérent. */
    #[ORM\OneToOne(targetEntity: User::class, inversedBy: 'adherent')]
    #[ORM\JoinColumn(nullable: true, unique: true, onDelete: 'SET NULL')]
    private ?User $user = null;

    public function __construct(
        string $numeroCarte,
        string $nom,
        string $prenom,
        Formule $formule,
        \DateTimeImmutable $finAbonnement,
    ) {
        $this->numeroCarte = $numeroCarte;
        $this->nom = $nom;
        $this->prenom = $prenom;
        $this->formule = $formule;
        $this->finAbonnement = $finAbonnement;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumeroCarte(): string
    {
        return $this->numeroCarte;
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

    public function getPrenom(): string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): static
    {
        $this->prenom = $prenom;

        return $this;
    }

    public function getNomComplet(): string
    {
        return $this->prenom.' '.$this->nom;
    }

    public function getFinAbonnement(): \DateTimeImmutable
    {
        return $this->finAbonnement;
    }

    public function setFinAbonnement(\DateTimeImmutable $finAbonnement): static
    {
        $this->finAbonnement = $finAbonnement;

        return $this;
    }

    /** L'abonnement couvre-t-il la date donnée (dernier jour inclus, heure ignorée) ? */
    public function abonnementActifLe(\DateTimeImmutable $date): bool
    {
        return $date->format('Y-m-d') <= $this->finAbonnement->format('Y-m-d');
    }

    public function getFormule(): Formule
    {
        return $this->formule;
    }

    public function setFormule(Formule $formule): static
    {
        $this->formule = $formule;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    /** Lie (ou délie avec null) le compte en ligne, en synchronisant les deux côtés. */
    public function setUser(?User $user): static
    {
        if ($this->user === $user) {
            return $this;
        }

        $this->user?->lierAdherent(null);
        $user?->getAdherent()?->setUser(null);

        $this->user = $user;
        $user?->lierAdherent($this);

        return $this;
    }

    public function __toString(): string
    {
        return $this->getNomComplet().' ('.$this->numeroCarte.')';
    }
}
