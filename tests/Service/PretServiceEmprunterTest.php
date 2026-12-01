<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Pret;
use App\Entity\Reservation;
use App\Enum\StatutExemplaire;
use App\Enum\StatutReservation;
use App\Enum\TypePenalite;
use App\Exception\RegleMetierException;
use App\Factory\PenaliteFactory;
use App\Factory\ReservationFactory;
use App\Service\PretService;

final class PretServiceEmprunterTest extends ServiceTestCase
{
    public function testUnEmpruntCreeLePretEtRendLExemplaireEmprunte(): void
    {
        $adherent = $this->adherent();
        $exemplaire = $this->exemplaire();

        $pret = self::service(PretService::class)->emprunter($adherent, $exemplaire);

        $pret = $this->relire($pret);
        self::assertTrue($pret->estEnCours());
        self::assertSame(self::MAINTENANT, $pret->getDebut()->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-22', $pret->getEcheance()->format('Y-m-d'), 'Échéance = aujourd\'hui + durée de la formule (21 j)');
        self::assertSame(StatutExemplaire::EMPRUNTE, $pret->getExemplaire()->getStatut());
    }

    public function testRefuseSiLAbonnementAExpire(): void
    {
        $adherent = $this->adherent(['finAbonnement' => new \DateTimeImmutable('2026-11-30')]);

        $this->expectExceptionObject(RegleMetierException::abonnementExpire($adherent));
        self::service(PretService::class)->emprunter($adherent, $this->exemplaire());
    }

    public function testLeDernierJourDAbonnementPermetEncoreDEmprunter(): void
    {
        $adherent = $this->adherent(['finAbonnement' => new \DateTimeImmutable('2026-12-01')]);

        self::assertInstanceOf(Pret::class, self::service(PretService::class)->emprunter($adherent, $this->exemplaire()));
    }

    public function testRefuseAuDelaDe20MadDImpayes(): void
    {
        $adherent = $this->adherent();
        PenaliteFactory::createOne(['adherent' => $adherent, 'montant' => '15.00']);
        PenaliteFactory::createOne(['adherent' => $adherent, 'montant' => '5.50']);
        PenaliteFactory::createOne(['adherent' => $adherent, 'montant' => '100.00', 'payee' => true]);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('doit 20,50 MAD de pénalités impayées : au-delà de 20,00 MAD, les prêts et les réservations sont bloqués.');
        self::service(PretService::class)->emprunter($adherent, $this->exemplaire());
    }

    public function testExactement20MadDImpayesNeBloquePas(): void
    {
        $adherent = $this->adherent();
        PenaliteFactory::createOne(['adherent' => $adherent, 'type' => TypePenalite::PERTE, 'montant' => '20.00']);

        self::assertInstanceOf(Pret::class, self::service(PretService::class)->emprunter($adherent, $this->exemplaire()));
    }

    public function testRefuseQuandLeQuotaDeLaFormuleEstAtteint(): void
    {
        $adherent = $this->adherent();
        foreach (range(1, 3) as $i) {
            $this->pretEnCours($adherent, $this->exemplaire($this->oeuvre("Livre $i")));
        }

        $this->expectExceptionObject(RegleMetierException::quotaPretsAtteint($adherent));
        self::service(PretService::class)->emprunter($adherent, $this->exemplaire());
    }

    public function testLesPretsRendusNeComptentPasDansLeQuota(): void
    {
        $adherent = $this->adherent();
        foreach (range(1, 3) as $i) {
            $pret = $this->pretEnCours($adherent, $this->exemplaire($this->oeuvre("Livre $i")));
            $pret->enregistrerRetour(new \DateTimeImmutable('2026-11-30'));
        }
        $this->em()->flush();

        self::assertInstanceOf(Pret::class, self::service(PretService::class)->emprunter($adherent, $this->exemplaire()));
    }

    /** @return iterable<string, array{StatutExemplaire}> */
    public static function statutsIndisponibles(): iterable
    {
        foreach ([StatutExemplaire::EMPRUNTE, StatutExemplaire::EN_TRANSIT, StatutExemplaire::PERDU, StatutExemplaire::RETIRE] as $statut) {
            yield $statut->name => [$statut];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('statutsIndisponibles')]
    public function testRefuseUnExemplaireNonDisponible(StatutExemplaire $statut): void
    {
        $exemplaire = $this->exemplaire(attributs: ['statut' => $statut]);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage("L'exemplaire {$exemplaire->getCodeBarre()} n'est pas disponible (statut : ".mb_strtolower($statut->libelle()).').');
        self::service(PretService::class)->emprunter($this->adherent(), $exemplaire);
    }

    public function testUnExemplaireMisDeCotePeutEtreEmprunteParSonReservantEtHonoreLaReservation(): void
    {
        $reservant = $this->adherent();
        $exemplaire = $this->exemplaire(attributs: ['statut' => StatutExemplaire::MIS_DE_COTE]);
        $reservation = ReservationFactory::createOne([
            'adherent' => $reservant, 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->centre,
            'exemplaire' => $exemplaire, 'statut' => StatutReservation::A_RETIRER, 'limiteRetrait' => new \DateTimeImmutable('2026-12-05'),
        ]);

        self::service(PretService::class)->emprunter($reservant, $exemplaire);

        self::assertSame(StatutReservation::HONOREE, $this->relire($reservation)->getStatut());
    }

    public function testUnExemplaireMisDeCotePourUnAutreAdherentEstRefuse(): void
    {
        $exemplaire = $this->exemplaire(attributs: ['statut' => StatutExemplaire::MIS_DE_COTE]);
        ReservationFactory::createOne([
            'adherent' => $this->adherent(), 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->centre,
            'exemplaire' => $exemplaire, 'statut' => StatutReservation::A_RETIRER, 'limiteRetrait' => new \DateTimeImmutable('2026-12-05'),
        ]);

        $this->expectExceptionObject(RegleMetierException::exemplaireMisDeCotePourUnAutre($exemplaire));
        self::service(PretService::class)->emprunter($this->adherent(), $exemplaire);
    }

    public function testEmprunterUneOeuvreQuOnAttendaitHonoreLaReservationEnFile(): void
    {
        $adherent = $this->adherent();
        $exemplaire = $this->exemplaire();
        $reservation = ReservationFactory::createOne(['adherent' => $adherent, 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->centre]);

        self::service(PretService::class)->emprunter($adherent, $exemplaire);

        $reservation = $this->relire($reservation);
        self::assertSame(StatutReservation::HONOREE, $reservation->getStatut());
        self::assertSame($exemplaire->getId(), $reservation->getExemplaire()?->getId());
    }

    public function testUnRefusNeModifieRienEtLaisseLEntityManagerUtilisable(): void
    {
        $adherent = $this->adherent(['finAbonnement' => new \DateTimeImmutable('2026-01-01')]);
        $exemplaire = $this->exemplaire();

        try {
            self::service(PretService::class)->emprunter($adherent, $exemplaire);
            self::fail('Exception attendue');
        } catch (RegleMetierException) {
        }

        self::assertTrue($this->em()->isOpen());
        self::assertSame(0, $this->em()->getRepository(Pret::class)->count([]));
        self::assertSame(StatutExemplaire::DISPONIBLE, $this->relire($exemplaire)->getStatut());
        self::assertSame(0, $this->em()->getRepository(Reservation::class)->count([]));
    }
}
