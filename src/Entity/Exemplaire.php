<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\EtatExemplaire;
use App\Enum\StatutExemplaire;
use App\Repository\ExemplaireRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Objet physique. Les changements de statut relèvent des services métier
 * (prêt, retour, transfert…), pas des contrôleurs.
 */
#[ORM\Entity(repositoryClass: ExemplaireRepository::class)]
#[ORM\Index(name: 'idx_exemplaire_statut', columns: ['statut'])]
#[UniqueEntity(fields: ['codeBarre'], message: 'Ce code-barres est déjà attribué.')]
class Exemplaire
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 32, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 32)]
    private string $codeBarre;

    #[ORM\ManyToOne(inversedBy: 'exemplaires')]
    #[ORM\JoinColumn(nullable: false)]
    private Edition $edition;

    /** Site propriétaire : l'exemplaire y retourne après un prêt ou un transfert. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Site $siteRattachement;

    /** Site où se trouve physiquement l'exemplaire (= site de départ pendant un transit). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Site $siteActuel;

    #[ORM\Column(length: 20, enumType: StatutExemplaire::class)]
    private StatutExemplaire $statut = StatutExemplaire::DISPONIBLE;

    #[ORM\Column(length: 10, enumType: EtatExemplaire::class)]
    private EtatExemplaire $etat = EtatExemplaire::BON;

    /** Montant de la pénalité de perte et plafond de la pénalité de retard. Chaîne : type DECIMAL de Doctrine. */
    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2)]
    #[Assert\PositiveOrZero]
    private string $prixRemplacement;

    public function __construct(string $codeBarre, Edition $edition, Site $siteRattachement, string $prixRemplacement)
    {
        $this->codeBarre = $codeBarre;
        $this->edition = $edition;
        $this->siteRattachement = $siteRattachement;
        $this->siteActuel = $siteRattachement;
        $this->prixRemplacement = $prixRemplacement;
        $edition->ajouterExemplaire($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCodeBarre(): string
    {
        return $this->codeBarre;
    }

    public function getEdition(): Edition
    {
        return $this->edition;
    }

    public function getSiteRattachement(): Site
    {
        return $this->siteRattachement;
    }

    public function setSiteRattachement(Site $site): static
    {
        $this->siteRattachement = $site;

        return $this;
    }

    public function getSiteActuel(): Site
    {
        return $this->siteActuel;
    }

    public function setSiteActuel(Site $site): static
    {
        $this->siteActuel = $site;

        return $this;
    }

    public function estHorsSiteRattachement(): bool
    {
        return $this->siteActuel !== $this->siteRattachement;
    }

    public function getStatut(): StatutExemplaire
    {
        return $this->statut;
    }

    public function setStatut(StatutExemplaire $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getEtat(): EtatExemplaire
    {
        return $this->etat;
    }

    public function setEtat(EtatExemplaire $etat): static
    {
        $this->etat = $etat;

        return $this;
    }

    public function getPrixRemplacement(): string
    {
        return $this->prixRemplacement;
    }

    public function setPrixRemplacement(string $prixRemplacement): static
    {
        $this->prixRemplacement = $prixRemplacement;

        return $this;
    }

    public function __toString(): string
    {
        return $this->codeBarre;
    }
}
