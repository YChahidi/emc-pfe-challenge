<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Exemplaire;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfert;
use App\Enum\MotifTransfert;
use App\Enum\StatutExemplaire;
use App\Enum\StatutReservation;
use App\Exception\RegleMetierException;
use App\Factory\EditionFactory;
use App\Factory\PenaliteFactory;
use App\Factory\ReservationFactory;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class ReservationServiceTest extends ServiceTestCase
{
    // ——— Réserver ———

    public function testSansExemplaireDisponibleLaReservationEntreDansLaFile(): void
    {
        $exemplaire = $this->exemplaire();
        $this->pretEnCours($this->adherent(), $exemplaire);

        $reservation = self::service(ReservationService::class)->reserver($this->adherent(), $exemplaire->getEdition()->getOeuvre(), $this->centre);

        $reservation = $this->relire($reservation);
        self::assertSame(StatutReservation::EN_ATTENTE, $reservation->getStatut());
        self::assertNull($reservation->getExemplaire());
        self::assertSame(self::MAINTENANT, $reservation->getCreeeLe()->format('Y-m-d H:i:s'));
    }

    public function testUnExemplaireDisponibleAuSiteDeRetraitEstMisDeCoteAussitot(): void
    {
        $exemplaire = $this->exemplaire(site: $this->centre);

        $reservation = self::service(ReservationService::class)->reserver($this->adherent(), $exemplaire->getEdition()->getOeuvre(), $this->centre);

        $reservation = $this->relire($reservation);
        self::assertSame(StatutReservation::A_RETIRER, $reservation->getStatut());
        self::assertSame('2026-12-08', $reservation->getLimiteRetrait()?->format('Y-m-d'));
        self::assertSame(StatutExemplaire::MIS_DE_COTE, $reservation->getExemplaire()?->getStatut());
    }

    public function testUnExemplaireDisponibleSeulementALAutreSiteEstEnvoyeParTransfert(): void
    {
        $exemplaire = $this->exemplaire(site: $this->talborjt);

        $reservation = self::service(ReservationService::class)->reserver($this->adherent(), $exemplaire->getEdition()->getOeuvre(), $this->centre);

        $reservation = $this->relire($reservation);
        self::assertSame(StatutReservation::EN_ATTENTE, $reservation->getStatut());
        self::assertSame(StatutExemplaire::EN_TRANSIT, $reservation->getExemplaire()?->getStatut());
        $transfert = $this->em()->getRepository(Transfert::class)->findOneBy([]);
        self::assertSame(MotifTransfert::RESERVATION, $transfert->getMotif());
        self::assertSame('Médiathèque Centre', $transfert->getSiteArrivee()->getNom());
    }

    public function testUnExemplaireDuSiteDeRetraitEstPrefereAUnTransfert(): void
    {
        $oeuvre = $this->oeuvre();
        $this->exemplaire($oeuvre, $this->talborjt);
        $surPlace = $this->exemplaire($oeuvre, $this->centre);

        $reservation = self::service(ReservationService::class)->reserver($this->adherent(), $oeuvre, $this->centre);

        self::assertSame($surPlace->getId(), $this->relire($reservation)->getExemplaire()?->getId());
        self::assertSame(0, $this->em()->getRepository(Transfert::class)->count([]));
    }

    public function testRefuseeSiLAbonnementAExpire(): void
    {
        $adherent = $this->adherent(['finAbonnement' => new \DateTimeImmutable('2026-11-01')]);

        $this->expectExceptionObject(RegleMetierException::abonnementExpire($adherent));
        self::service(ReservationService::class)->reserver($adherent, $this->oeuvre(), $this->centre);
    }

    public function testRefuseeAuDelaDe20MadDImpayes(): void
    {
        $adherent = $this->adherent();
        PenaliteFactory::createOne(['adherent' => $adherent, 'montant' => '25.00']);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('25,00 MAD de pénalités impayées');
        self::service(ReservationService::class)->reserver($adherent, $this->oeuvre(), $this->centre);
    }

    public function testRefuseeQuandLeQuotaDeReservationsEstAtteint(): void
    {
        $adherent = $this->adherent();
        ReservationFactory::createOne(['adherent' => $adherent, 'oeuvre' => $this->oeuvre('A'), 'siteRetrait' => $this->centre]);
        ReservationFactory::createOne(['adherent' => $adherent, 'oeuvre' => $this->oeuvre('B'), 'siteRetrait' => $this->centre, 'statut' => StatutReservation::A_RETIRER]);

        $this->expectExceptionObject(RegleMetierException::quotaReservationsAtteint($adherent));
        self::service(ReservationService::class)->reserver($adherent, $this->oeuvre('C'), $this->centre);
    }

    public function testLesReservationsTermineesNeComptentPasDansLeQuota(): void
    {
        $adherent = $this->adherent();
        foreach ([StatutReservation::HONOREE, StatutReservation::ANNULEE, StatutReservation::EXPIREE] as $statut) {
            ReservationFactory::createOne(['adherent' => $adherent, 'oeuvre' => $this->oeuvre($statut->name), 'siteRetrait' => $this->centre, 'statut' => $statut]);
        }

        self::assertInstanceOf(Reservation::class, self::service(ReservationService::class)->reserver($adherent, $this->oeuvre(), $this->centre));
    }

    public function testRefuseeSiLAdherentADejaUnExemplaireDeLOeuvreMemeDUneAutreEdition(): void
    {
        $adherent = $this->adherent();
        $oeuvre = $this->oeuvre();
        $autreEdition = $this->exemplaire(attributs: ['edition' => EditionFactory::createOne(['oeuvre' => $oeuvre])]);
        $this->pretEnCours($adherent, $autreEdition);

        $this->expectExceptionObject(RegleMetierException::oeuvreDejaEmpruntee($oeuvre));
        self::service(ReservationService::class)->reserver($adherent, $oeuvre, $this->centre);
    }

    public function testRefuseeSiLOeuvreEstDejaReservee(): void
    {
        $adherent = $this->adherent();
        $oeuvre = $this->oeuvre();
        ReservationFactory::createOne(['adherent' => $adherent, 'oeuvre' => $oeuvre, 'siteRetrait' => $this->talborjt]);

        $this->expectExceptionObject(RegleMetierException::oeuvreDejaReservee($oeuvre));
        self::service(ReservationService::class)->reserver($adherent, $oeuvre, $this->centre);
    }

    // ——— Annuler ———

    public function testAnnulerUneReservationEnFile(): void
    {
        $reservation = ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $this->oeuvre(), 'siteRetrait' => $this->centre]);

        self::service(ReservationService::class)->annuler($reservation);

        self::assertSame(StatutReservation::ANNULEE, $this->relire($reservation)->getStatut());
    }

    public function testAnnulerUneReservationARetirerPasseLExemplaireAuSuivant(): void
    {
        [$reservation, $exemplaire] = $this->reservationARetirer('2026-12-05');
        $suivant = ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->centre]);

        self::service(ReservationService::class)->annuler($reservation);

        self::assertSame(StatutReservation::ANNULEE, $this->relire($reservation)->getStatut());
        $suivant = $this->relire($suivant);
        self::assertSame(StatutReservation::A_RETIRER, $suivant->getStatut());
        self::assertSame($exemplaire->getId(), $suivant->getExemplaire()?->getId());
        self::assertSame('2026-12-08', $suivant->getLimiteRetrait()?->format('Y-m-d'), 'Le suivant a ses propres 7 jours');
    }

    public function testAnnulerUneReservationARetirerSansSuivantRendLExemplaireDisponible(): void
    {
        [$reservation, $exemplaire] = $this->reservationARetirer('2026-12-05');

        self::service(ReservationService::class)->annuler($reservation);

        self::assertSame(StatutExemplaire::DISPONIBLE, $this->relire($exemplaire)->getStatut());
    }

    public function testAnnulerPendantLeTransitLaisseLExemplaireEnRoute(): void
    {
        $exemplaire = $this->exemplaire(attributs: ['statut' => StatutExemplaire::EN_TRANSIT]);
        $reservation = ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->talborjt, 'exemplaire' => $exemplaire]);

        self::service(ReservationService::class)->annuler($reservation);

        self::assertSame(StatutReservation::ANNULEE, $this->relire($reservation)->getStatut());
        self::assertSame(StatutExemplaire::EN_TRANSIT, $this->relire($exemplaire)->getStatut(), 'Réattribué à la réception');
    }

    public function testUneReservationHonoreeNePeutPlusEtreAnnulee(): void
    {
        $reservation = ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $this->oeuvre(), 'siteRetrait' => $this->centre, 'statut' => StatutReservation::HONOREE]);

        $this->expectExceptionObject(RegleMetierException::reservationNonAnnulable(StatutReservation::HONOREE));
        self::service(ReservationService::class)->annuler($reservation);
    }

    // ——— Expirer ———

    public function testUneReservationNonRetireeExpireEtLExemplairePasseAuSuivant(): void
    {
        [$expiree, $exemplaire] = $this->reservationARetirer('2026-11-30'); // dernier jour : hier
        [$encoreValable] = $this->reservationARetirer('2026-12-01'); // dernier jour : aujourd'hui
        $suivant = ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->centre]);

        self::assertSame(1, self::service(ReservationService::class)->expirer());

        self::assertSame(StatutReservation::EXPIREE, $this->relire($expiree)->getStatut());
        self::assertSame(StatutReservation::A_RETIRER, $this->relire($encoreValable)->getStatut());
        $suivant = $this->relire($suivant);
        self::assertSame(StatutReservation::A_RETIRER, $suivant->getStatut());
        self::assertSame($exemplaire->getId(), $suivant->getExemplaire()?->getId());
    }

    public function testUnExemplaireExpireHorsDeSonSiteRetourneChezLui(): void
    {
        [, $exemplaire] = $this->reservationARetirer('2026-11-25', siteRattachement: $this->talborjt);

        self::service(ReservationService::class)->expirer();

        self::assertSame(StatutExemplaire::EN_TRANSIT, $this->relire($exemplaire)->getStatut());
        self::assertSame(MotifTransfert::RETOUR_SITE_ORIGINE, $this->em()->getRepository(Transfert::class)->findOneBy([])->getMotif());
    }

    public function testLaCommandeConsoleExpireLesReservations(): void
    {
        $this->reservationARetirer('2026-11-28');
        $this->reservationARetirer('2026-11-29');

        $commande = new CommandTester((new Application(self::$kernel))->find('app:reservations:expirer'));
        $commande->execute([]);

        $commande->assertCommandIsSuccessful();
        self::assertStringContainsString('2 réservations expirées.', $commande->getDisplay());
    }

    /**
     * Réservation A_RETIRER avec son exemplaire mis de côté au Centre.
     *
     * @return array{Reservation, Exemplaire}
     */
    private function reservationARetirer(string $limiteRetrait, ?Site $siteRattachement = null): array
    {
        $exemplaire = $this->exemplaire(site: $siteRattachement ?? $this->centre, attributs: ['statut' => StatutExemplaire::MIS_DE_COTE]);
        $exemplaire->setSiteActuel($this->centre);
        $reservation = ReservationFactory::createOne([
            'adherent' => $this->adherent(), 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->centre,
            'exemplaire' => $exemplaire, 'statut' => StatutReservation::A_RETIRER, 'limiteRetrait' => new \DateTimeImmutable($limiteRetrait),
            'creeeLe' => new \DateTimeImmutable('2026-11-10'),
        ]);
        $this->em()->flush();

        return [$reservation, $exemplaire];
    }
}
