<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PretRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Prêt d'un exemplaire. Jamais supprimé : un prêt en cours a `retour` à null.
 * Les règles d'autorisation (quota, pénalités, prolongation) sont dans les services.
 */
#[ORM\Entity(repositoryClass: PretRepository::class)]
#[ORM\Index(name: 'idx_pret_exemplaire_retour', columns: ['exemplaire_id', 'retour'])]
#[ORM\Index(name: 'idx_pret_adherent_retour', columns: ['adherent_id', 'retour'])]
#[ORM\Index(name: 'idx_pret_echeance', columns: ['echeance'])]
class Pret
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
    private Exemplaire $exemplaire;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $debut;

    /** Dernier jour inclus pour rendre le document sans retard. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $echeance;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $retour = null;

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true, 'default' => 0])]
    private int $nbProlongations = 0;

    public function __construct(Adherent $adherent, Exemplaire $exemplaire, \DateTimeImmutable $debut, \DateTimeImmutable $echeance)
    {
        $this->adherent = $adherent;
        $this->exemplaire = $exemplaire;
        $this->debut = $debut;
        $this->echeance = $echeance;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAdherent(): Adherent
    {
        return $this->adherent;
    }

    public function getExemplaire(): Exemplaire
    {
        return $this->exemplaire;
    }

    public function getDebut(): \DateTimeImmutable
    {
        return $this->debut;
    }

    public function getEcheance(): \DateTimeImmutable
    {
        return $this->echeance;
    }

    public function getRetour(): ?\DateTimeImmutable
    {
        return $this->retour;
    }

    public function getNbProlongations(): int
    {
        return $this->nbProlongations;
    }

    public function estEnCours(): bool
    {
        return null === $this->retour;
    }

    /** À appeler par le service de retour, qui gère aussi le statut de l'exemplaire. */
    public function enregistrerRetour(\DateTimeImmutable $retour): static
    {
        if (!$this->estEnCours()) {
            throw new \LogicException('Ce prêt a déjà été rendu.');
        }
        $this->retour = $retour;

        return $this;
    }

    /** À appeler par le service de prolongation, après vérification des règles. */
    public function prolonger(\DateTimeImmutable $nouvelleEcheance): static
    {
        if (!$this->estEnCours()) {
            throw new \LogicException('Impossible de prolonger un prêt rendu.');
        }
        if ($nouvelleEcheance <= $this->echeance) {
            throw new \InvalidArgumentException('La nouvelle échéance doit être postérieure à l\'actuelle.');
        }
        $this->echeance = $nouvelleEcheance;
        ++$this->nbProlongations;

        return $this;
    }

    /**
     * Jours de retard à la date donnée (ou à la date de retour si le prêt est rendu).
     * Rendre le jour de l'échéance = 0 jour de retard ; l'heure est ignorée.
     */
    public function joursDeRetardLe(\DateTimeImmutable $date): int
    {
        $reference = new \DateTimeImmutable(($this->retour ?? $date)->format('Y-m-d'));
        $echeance = new \DateTimeImmutable($this->echeance->format('Y-m-d'));

        return $reference > $echeance ? (int) $echeance->diff($reference)->days : 0;
    }

    public function estEnRetardLe(\DateTimeImmutable $date): bool
    {
        return $this->joursDeRetardLe($date) > 0;
    }

    public function __toString(): string
    {
        return $this->exemplaire->getCodeBarre().' — '.$this->adherent->getNomComplet().' ('.$this->debut->format('d/m/Y').')';
    }
}
