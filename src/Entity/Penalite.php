<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TypePenalite;
use App\Repository\PenaliteRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Montant dû par un adhérent. Le calcul du montant est fait par le service de pénalités. */
#[ORM\Entity(repositoryClass: PenaliteRepository::class)]
#[ORM\Index(name: 'idx_penalite_adherent_payee', columns: ['adherent_id', 'payee'])]
class Penalite
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Adherent $adherent;

    /** Prêt à l'origine de la pénalité (null pour une pénalité saisie hors prêt). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Pret $pret;

    #[ORM\Column(length: 20, enumType: TypePenalite::class)]
    private TypePenalite $type;

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2)]
    #[Assert\Positive]
    private string $montant;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeeLe;

    #[ORM\Column(options: ['default' => false])]
    private bool $payee = false;

    public function __construct(Adherent $adherent, TypePenalite $type, string $montant, \DateTimeImmutable $creeeLe, ?Pret $pret = null)
    {
        $this->adherent = $adherent;
        $this->type = $type;
        $this->montant = $montant;
        $this->creeeLe = $creeeLe;
        $this->pret = $pret;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAdherent(): Adherent
    {
        return $this->adherent;
    }

    public function getPret(): ?Pret
    {
        return $this->pret;
    }

    public function getType(): TypePenalite
    {
        return $this->type;
    }

    public function getMontant(): string
    {
        return $this->montant;
    }

    public function getCreeeLe(): \DateTimeImmutable
    {
        return $this->creeeLe;
    }

    public function estPayee(): bool
    {
        return $this->payee;
    }

    public function marquerPayee(): static
    {
        $this->payee = true;

        return $this;
    }
}
