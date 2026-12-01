<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Penalite;
use App\Enum\EtatExemplaire;
use App\Enum\StatutExemplaire;
use App\Enum\TypePenalite;
use App\Exception\RegleMetierException;
use App\Service\IncidentService;
use PHPUnit\Framework\Attributes\DataProvider;

final class IncidentServiceTest extends ServiceTestCase
{
    public function testUnePerteClotLePretEtCouteLePrixDeRemplacement(): void
    {
        $adherent = $this->adherent();
        $exemplaire = $this->exemplaire(attributs: ['prixRemplacement' => '95.50']);
        $pret = $this->pretEnCours($adherent, $exemplaire, ilYaJours: 40); // en retard aussi

        $penalite = self::service(IncidentService::class)->declarerPerte($pret);

        $pret = $this->relire($pret);
        self::assertFalse($pret->estEnCours());
        self::assertSame(self::MAINTENANT, $pret->getRetour()?->format('Y-m-d H:i:s'));
        self::assertSame(StatutExemplaire::PERDU, $pret->getExemplaire()->getStatut());
        $penalites = $this->em()->getRepository(Penalite::class)->findAll();
        self::assertCount(1, $penalites, 'Pas de pénalité de retard en plus de la perte');
        self::assertSame(TypePenalite::PERTE, $penalites[0]->getType());
        self::assertSame('95.50', $penalites[0]->getMontant());
        self::assertSame($adherent->getId(), $penalites[0]->getAdherent()->getId());
        self::assertSame($penalite->getId(), $penalites[0]->getId());
    }

    public function testOnNeDeclarePasPerduUnPretDejaRendu(): void
    {
        $pret = $this->pretEnCours($this->adherent(), $this->exemplaire());
        $pret->enregistrerRetour(new \DateTimeImmutable('2026-11-30 15:00'));
        $this->em()->flush();

        $this->expectExceptionObject(RegleMetierException::pretDejaClos($pret));
        self::service(IncidentService::class)->declarerPerte($pret);
    }

    public function testUneDegradationCreeLaPenaliteEtMarqueLExemplaireAbime(): void
    {
        $exemplaire = $this->exemplaire();
        $pret = $this->pretEnCours($this->adherent(), $exemplaire);
        $pret->enregistrerRetour(new \DateTimeImmutable('2026-12-01 09:30'));
        $this->em()->flush();

        $penalite = self::service(IncidentService::class)->declarerDegradation($pret, '30,00');

        self::assertSame('30.00', $this->relire($penalite)->getMontant());
        self::assertSame(TypePenalite::DEGRADATION, $penalite->getType());
        $exemplaire = $this->relire($exemplaire);
        self::assertSame(EtatExemplaire::ABIME, $exemplaire->getEtat());
        self::assertSame(StatutExemplaire::EMPRUNTE, $exemplaire->getStatut(), 'Le statut n\'est pas touché');
    }

    /** @return iterable<string, array{string}> */
    public static function montantsInvalides(): iterable
    {
        yield 'zéro' => ['0'];
        yield 'au-delà du prix de remplacement' => ['80.01'];
        yield 'pas un nombre' => ['trente'];
        yield 'négatif' => ['-5'];
    }

    #[DataProvider('montantsInvalides')]
    public function testLeMontantDUneDegradationEstControle(string $montant): void
    {
        $exemplaire = $this->exemplaire(attributs: ['prixRemplacement' => '80.00']);
        $pret = $this->pretEnCours($this->adherent(), $exemplaire);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('ne pas dépasser le prix de remplacement de '.$exemplaire->getCodeBarre().' (80,00 MAD)');
        self::service(IncidentService::class)->declarerDegradation($pret, $montant);
    }

    public function testUneDegradationAuPrixDeRemplacementEstAcceptee(): void
    {
        $pret = $this->pretEnCours($this->adherent(), $this->exemplaire(attributs: ['prixRemplacement' => '80.00']));

        self::assertSame('80.00', self::service(IncidentService::class)->declarerDegradation($pret, '80')->getMontant());
    }
}
