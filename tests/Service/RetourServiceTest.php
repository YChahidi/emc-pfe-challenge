<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Penalite;
use App\Entity\Transfert;
use App\Enum\MotifTransfert;
use App\Enum\StatutExemplaire;
use App\Enum\StatutReservation;
use App\Enum\TypePenalite;
use App\Exception\RegleMetierException;
use App\Factory\PenaliteFactory;
use App\Factory\ReservationFactory;
use App\Service\RetourService;

final class RetourServiceTest extends ServiceTestCase
{
    public function testUnRetourALHeureClotLePretSansPenaliteEtRemetLExemplaireEnRayon(): void
    {
        $exemplaire = $this->exemplaire();
        $pret = $this->pretEnCours($this->adherent(), $exemplaire, ilYaJours: 10);

        self::service(RetourService::class)->rendre($exemplaire, $this->centre);

        $pret = $this->relire($pret);
        self::assertSame(self::MAINTENANT, $pret->getRetour()?->format('Y-m-d H:i:s'));
        self::assertSame(StatutExemplaire::DISPONIBLE, $pret->getExemplaire()->getStatut());
        self::assertSame(0, $this->em()->getRepository(Penalite::class)->count([]));
    }

    public function testRendreLeJourDeLEcheanceNEstPasUnRetard(): void
    {
        $exemplaire = $this->exemplaire();
        $this->pretEnCours($this->adherent(), $exemplaire, ilYaJours: 21); // échéance = aujourd'hui

        self::service(RetourService::class)->rendre($exemplaire, $this->centre);

        self::assertSame(0, $this->em()->getRepository(Penalite::class)->count([]));
    }

    public function testUnRetardDeDixJoursCoute5MadSurLeCompteDeLAdherent(): void
    {
        $adherent = $this->adherent();
        $exemplaire = $this->exemplaire();
        $pret = $this->pretEnCours($adherent, $exemplaire, ilYaJours: 31); // échéance il y a 10 jours

        self::service(RetourService::class)->rendre($exemplaire, $this->centre);

        $penalites = $this->em()->getRepository(Penalite::class)->findAll();
        self::assertCount(1, $penalites);
        self::assertSame(TypePenalite::RETARD, $penalites[0]->getType());
        self::assertSame('5.00', $penalites[0]->getMontant());
        self::assertFalse($penalites[0]->estPayee());
        self::assertSame($adherent->getId(), $penalites[0]->getAdherent()->getId());
        self::assertSame($pret->getId(), $penalites[0]->getPret()?->getId());
    }

    public function testLaPenaliteDeRetardEstPlafonneeAuPrixDeRemplacement(): void
    {
        $exemplaire = $this->exemplaire(attributs: ['prixRemplacement' => '3.00']);
        $this->pretEnCours($this->adherent(), $exemplaire, ilYaJours: 31);

        self::service(RetourService::class)->rendre($exemplaire, $this->centre);

        self::assertSame('3.00', $this->em()->getRepository(Penalite::class)->findAll()[0]->getMontant());
    }

    public function testLeRetourResteAutoriseAvecAbonnementExpireEtImpayes(): void
    {
        $adherent = $this->adherent(['finAbonnement' => new \DateTimeImmutable('2026-01-01')]);
        PenaliteFactory::createOne(['adherent' => $adherent, 'montant' => '50.00']);
        $exemplaire = $this->exemplaire();
        $this->pretEnCours($adherent, $exemplaire);

        self::service(RetourService::class)->rendre($exemplaire, $this->centre);

        self::assertSame(StatutExemplaire::DISPONIBLE, $this->relire($exemplaire)->getStatut());
    }

    public function testLePremierReservantDuMemeSiteEstServiEtASeptJoursPourRetirer(): void
    {
        $exemplaire = $this->exemplaire();
        $oeuvre = $exemplaire->getEdition()->getOeuvre();
        $this->pretEnCours($this->adherent(), $exemplaire);
        $premier = ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $oeuvre, 'siteRetrait' => $this->centre, 'creeeLe' => new \DateTimeImmutable('2026-11-20 09:00')]);
        $second = ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $oeuvre, 'siteRetrait' => $this->centre, 'creeeLe' => new \DateTimeImmutable('2026-11-25 09:00')]);

        self::service(RetourService::class)->rendre($exemplaire, $this->centre);

        $premier = $this->relire($premier);
        self::assertSame(StatutReservation::A_RETIRER, $premier->getStatut());
        self::assertSame($exemplaire->getId(), $premier->getExemplaire()?->getId());
        self::assertSame('2026-12-08', $premier->getLimiteRetrait()?->format('Y-m-d'), '7 jours de retrait');
        self::assertSame(StatutExemplaire::MIS_DE_COTE, $premier->getExemplaire()->getStatut());
        self::assertSame(StatutReservation::EN_ATTENTE, $this->relire($second)->getStatut());
    }

    public function testUnReservantDeLAutreSiteDeclencheUnTransfert(): void
    {
        $exemplaire = $this->exemplaire();
        $this->pretEnCours($this->adherent(), $exemplaire);
        $reservation = ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->talborjt]);

        self::service(RetourService::class)->rendre($exemplaire, $this->centre);

        $reservation = $this->relire($reservation);
        self::assertSame(StatutReservation::EN_ATTENTE, $reservation->getStatut(), 'Le délai de retrait ne démarre qu\'à la réception');
        self::assertNull($reservation->getLimiteRetrait());
        self::assertSame($exemplaire->getId(), $reservation->getExemplaire()?->getId());
        self::assertSame(StatutExemplaire::EN_TRANSIT, $reservation->getExemplaire()->getStatut());
        $transfert = $this->em()->getRepository(Transfert::class)->findOneBy([]);
        self::assertSame(MotifTransfert::RESERVATION, $transfert->getMotif());
        self::assertSame('Médiathèque Centre', $transfert->getSiteDepart()->getNom());
        self::assertSame('Médiathèque Talborjt', $transfert->getSiteArrivee()->getNom());
        self::assertTrue($transfert->estEnCours());
    }

    public function testUneReservationDejaServieParUnAutreExemplaireNEstPasServieDeuxFois(): void
    {
        $oeuvre = $this->oeuvre();
        $enRoute = $this->exemplaire($oeuvre, attributs: ['statut' => StatutExemplaire::EN_TRANSIT]);
        ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $oeuvre, 'siteRetrait' => $this->talborjt, 'exemplaire' => $enRoute]);
        $exemplaire = $this->exemplaire($oeuvre);
        $this->pretEnCours($this->adherent(), $exemplaire);

        self::service(RetourService::class)->rendre($exemplaire, $this->centre);

        self::assertSame(StatutExemplaire::DISPONIBLE, $this->relire($exemplaire)->getStatut());
    }

    public function testRenduSurLAutreSiteSansReservantLExemplaireRentreChezLui(): void
    {
        $exemplaire = $this->exemplaire(site: $this->centre);
        $this->pretEnCours($this->adherent(), $exemplaire);

        self::service(RetourService::class)->rendre($exemplaire, $this->talborjt);

        $exemplaire = $this->relire($exemplaire);
        self::assertSame(StatutExemplaire::EN_TRANSIT, $exemplaire->getStatut());
        self::assertSame('Médiathèque Talborjt', $exemplaire->getSiteActuel()->getNom());
        $transfert = $this->em()->getRepository(Transfert::class)->findOneBy([]);
        self::assertSame(MotifTransfert::RETOUR_SITE_ORIGINE, $transfert->getMotif());
        self::assertSame('Médiathèque Centre', $transfert->getSiteArrivee()->getNom());
    }

    public function testRenduSurLeSiteDuReservantIlEstMisDeCoteSurPlace(): void
    {
        $exemplaire = $this->exemplaire(site: $this->centre);
        $this->pretEnCours($this->adherent(), $exemplaire);
        $reservation = ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->talborjt]);

        self::service(RetourService::class)->rendre($exemplaire, $this->talborjt);

        self::assertSame(StatutReservation::A_RETIRER, $this->relire($reservation)->getStatut());
        self::assertSame(0, $this->em()->getRepository(Transfert::class)->count([]), 'Aucun transfert : il est déjà au bon site');
    }

    public function testOnNeRendPasUnExemplaireQuiNEstPasEnPret(): void
    {
        $exemplaire = $this->exemplaire();

        $this->expectExceptionObject(RegleMetierException::aucunPretEnCours($exemplaire));
        self::service(RetourService::class)->rendre($exemplaire, $this->centre);
    }
}
