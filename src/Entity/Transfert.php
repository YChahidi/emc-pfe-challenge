<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MotifTransfert;
use App\Repository\TransfertRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Acheminement d'un exemplaire d'un site à l'autre. En cours tant que `recuLe` est null. */
#[ORM\Entity(repositoryClass: TransfertRepository::class)]
#[ORM\Index(name: 'idx_transfert_exemplaire_recu', columns: ['exemplaire_id', 'recu_le'])]
class Transfert
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Exemplaire $exemplaire;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Site $siteDepart;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Site $siteArrivee;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $envoyeLe;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $recuLe = null;

    #[ORM\Column(length: 30, enumType: MotifTransfert::class)]
    private MotifTransfert $motif;

    public function __construct(Exemplaire $exemplaire, Site $siteDepart, Site $siteArrivee, MotifTransfert $motif, \DateTimeImmutable $envoyeLe)
    {
        if ($siteDepart === $siteArrivee) {
            throw new \InvalidArgumentException('Le site d\'arrivée doit être différent du site de départ.');
        }
        $this->exemplaire = $exemplaire;
        $this->siteDepart = $siteDepart;
        $this->siteArrivee = $siteArrivee;
        $this->motif = $motif;
        $this->envoyeLe = $envoyeLe;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExemplaire(): Exemplaire
    {
        return $this->exemplaire;
    }

    public function getSiteDepart(): Site
    {
        return $this->siteDepart;
    }

    public function getSiteArrivee(): Site
    {
        return $this->siteArrivee;
    }

    public function getEnvoyeLe(): \DateTimeImmutable
    {
        return $this->envoyeLe;
    }

    public function getRecuLe(): ?\DateTimeImmutable
    {
        return $this->recuLe;
    }

    public function getMotif(): MotifTransfert
    {
        return $this->motif;
    }

    public function estEnCours(): bool
    {
        return null === $this->recuLe;
    }

    /** À appeler par le service de transfert, qui met à jour le site actuel et le statut de l'exemplaire. */
    public function enregistrerReception(\DateTimeImmutable $recuLe): static
    {
        if (!$this->estEnCours()) {
            throw new \LogicException('Ce transfert a déjà été réceptionné.');
        }
        $this->recuLe = $recuLe;

        return $this;
    }
}
