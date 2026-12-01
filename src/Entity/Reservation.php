<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\StatutReservation;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Réservation d'une œuvre (n'importe quel exemplaire convient), retirée sur le site choisi.
 * File d'attente : réservations EN_ATTENTE d'une œuvre, triées par `creeeLe`.
 */
#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\Index(name: 'idx_reservation_file', columns: ['oeuvre_id', 'statut', 'creee_le'])]
#[ORM\Index(name: 'idx_reservation_adherent_statut', columns: ['adherent_id', 'statut'])]
#[ORM\Index(name: 'idx_reservation_limite_retrait', columns: ['statut', 'limite_retrait'])]
class Reservation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Adherent $adherent;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Oeuvre $oeuvre;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Site $siteRetrait;

    /** Exemplaire attribué au retour d'un prêt (null tant que la réservation est en file). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Exemplaire $exemplaire = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeeLe;

    #[ORM\Column(length: 20, enumType: StatutReservation::class)]
    private StatutReservation $statut = StatutReservation::EN_ATTENTE;

    /** Dernier jour de retrait, fixé à la mise à disposition (A_RETIRER). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $limiteRetrait = null;

    public function __construct(Adherent $adherent, Oeuvre $oeuvre, Site $siteRetrait, \DateTimeImmutable $creeeLe)
    {
        $this->adherent = $adherent;
        $this->oeuvre = $oeuvre;
        $this->siteRetrait = $siteRetrait;
        $this->creeeLe = $creeeLe;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAdherent(): Adherent
    {
        return $this->adherent;
    }

    public function getOeuvre(): Oeuvre
    {
        return $this->oeuvre;
    }

    public function getSiteRetrait(): Site
    {
        return $this->siteRetrait;
    }

    public function getExemplaire(): ?Exemplaire
    {
        return $this->exemplaire;
    }

    public function setExemplaire(?Exemplaire $exemplaire): static
    {
        $this->exemplaire = $exemplaire;

        return $this;
    }

    public function getCreeeLe(): \DateTimeImmutable
    {
        return $this->creeeLe;
    }

    public function getStatut(): StatutReservation
    {
        return $this->statut;
    }

    /** Transitions contrôlées par le service de réservation. */
    public function setStatut(StatutReservation $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getLimiteRetrait(): ?\DateTimeImmutable
    {
        return $this->limiteRetrait;
    }

    public function setLimiteRetrait(?\DateTimeImmutable $limiteRetrait): static
    {
        $this->limiteRetrait = $limiteRetrait;

        return $this;
    }

    /** Une réservation EN_ATTENTE ou A_RETIRER compte dans le quota de la formule. */
    public function estActive(): bool
    {
        return \in_array($this->statut, [StatutReservation::EN_ATTENTE, StatutReservation::A_RETIRER], true);
    }
}
