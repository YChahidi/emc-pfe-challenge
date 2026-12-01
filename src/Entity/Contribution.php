<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\RoleContribution;
use App\Repository\ContributionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

/**
 * Participation d'un contributeur à une édition, avec un rôle.
 * Immuable : pour changer de rôle, on retire la contribution et on en crée une autre.
 */
#[ORM\Entity(repositoryClass: ContributionRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_contribution_edition_contributeur_role', columns: ['edition_id', 'contributeur_id', 'role'])]
#[UniqueEntity(fields: ['edition', 'contributeur', 'role'], message: 'Ce contributeur a déjà ce rôle sur cette édition.', errorPath: 'role')]
class Contribution
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'contributions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Edition $edition;

    #[ORM\ManyToOne(inversedBy: 'contributions')]
    #[ORM\JoinColumn(nullable: false)]
    private Contributeur $contributeur;

    #[ORM\Column(length: 20, enumType: RoleContribution::class)]
    private RoleContribution $role;

    /** Utiliser Edition::ajouterContributeur() plutôt que ce constructeur directement. */
    public function __construct(Edition $edition, Contributeur $contributeur, RoleContribution $role)
    {
        $this->edition = $edition;
        $this->contributeur = $contributeur;
        $this->role = $role;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEdition(): Edition
    {
        return $this->edition;
    }

    public function getContributeur(): Contributeur
    {
        return $this->contributeur;
    }

    public function getRole(): RoleContribution
    {
        return $this->role;
    }

    public function __toString(): string
    {
        return $this->contributeur->getNomComplet().' — '.$this->role->libelle();
    }
}
