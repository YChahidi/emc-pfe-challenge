<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Exemplaire;
use App\Entity\Site;
use App\Entity\Transfert;
use App\Enum\MotifTransfert;
use App\Enum\StatutExemplaire;
use App\Enum\StatutReservation;
use App\Exception\RegleMetierException;
use App\Factory\ReservationFactory;
use App\Factory\TransfertFactory;
use App\Service\TransfertService;

final class TransfertServiceTest extends ServiceTestCase
{
    public function testALaReceptionLeDocumentReserveEstMisDeCoteEtLeDelaiDemarre(): void
    {
        [$transfert, $exemplaire] = $this->transfertEnCours($this->centre, $this->talborjt, MotifTransfert::RESERVATION);
        $reservation = ReservationFactory::createOne([
            'adherent' => $this->adherent(), 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->talborjt,
            'exemplaire' => $exemplaire, 'creeeLe' => new \DateTimeImmutable('2026-11-25'),
        ]);

        self::service(TransfertService::class)->receptionner($transfert);

        $transfert = $this->relire($transfert);
        self::assertSame(self::MAINTENANT, $transfert->getRecuLe()?->format('Y-m-d H:i:s'));
        self::assertSame('Médiathèque Talborjt', $transfert->getExemplaire()->getSiteActuel()->getNom());
        self::assertSame(StatutExemplaire::MIS_DE_COTE, $transfert->getExemplaire()->getStatut());
        $reservation = $this->relire($reservation);
        self::assertSame(StatutReservation::A_RETIRER, $reservation->getStatut());
        self::assertSame('2026-12-08', $reservation->getLimiteRetrait()?->format('Y-m-d'), '7 jours à partir de la réception, pas de l\'envoi');
    }

    public function testSiLaReservationAEteAnnuleePendantLeTrajetLeReservantSuivantEstServi(): void
    {
        [$transfert, $exemplaire] = $this->transfertEnCours($this->centre, $this->talborjt, MotifTransfert::RESERVATION);
        $oeuvre = $exemplaire->getEdition()->getOeuvre();
        ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $oeuvre, 'siteRetrait' => $this->talborjt, 'exemplaire' => $exemplaire, 'statut' => StatutReservation::ANNULEE]);
        $suivant = ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $oeuvre, 'siteRetrait' => $this->talborjt]);

        self::service(TransfertService::class)->receptionner($transfert);

        self::assertSame(StatutReservation::A_RETIRER, $this->relire($suivant)->getStatut());
    }

    public function testSiLaReservationAEteAnnuleeEtPersonneNAttendLExemplaireRentreChezLui(): void
    {
        [$transfert, $exemplaire] = $this->transfertEnCours($this->centre, $this->talborjt, MotifTransfert::RESERVATION);
        ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->talborjt, 'exemplaire' => $exemplaire, 'statut' => StatutReservation::ANNULEE]);

        self::service(TransfertService::class)->receptionner($transfert);

        $retour = $this->em()->getRepository(Transfert::class)->findOneBy(['motif' => MotifTransfert::RETOUR_SITE_ORIGINE]);
        self::assertNotNull($retour);
        self::assertSame('Médiathèque Talborjt', $retour->getSiteDepart()->getNom());
        self::assertSame('Médiathèque Centre', $retour->getSiteArrivee()->getNom());
        self::assertSame(StatutExemplaire::EN_TRANSIT, $this->relire($exemplaire)->getStatut());
    }

    public function testRetourAuSiteDOrigineLExemplaireRedevientDisponible(): void
    {
        [$transfert, $exemplaire] = $this->transfertEnCours($this->talborjt, $this->centre, MotifTransfert::RETOUR_SITE_ORIGINE);

        self::service(TransfertService::class)->receptionner($transfert);

        $exemplaire = $this->relire($exemplaire);
        self::assertSame(StatutExemplaire::DISPONIBLE, $exemplaire->getStatut());
        self::assertFalse($exemplaire->estHorsSiteRattachement());
    }

    public function testRetourAuSiteDOrigineServantUnReservantDeCeSite(): void
    {
        [$transfert, $exemplaire] = $this->transfertEnCours($this->talborjt, $this->centre, MotifTransfert::RETOUR_SITE_ORIGINE);
        $reservation = ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->centre]);

        self::service(TransfertService::class)->receptionner($transfert);

        self::assertSame(StatutReservation::A_RETIRER, $this->relire($reservation)->getStatut());
    }

    public function testUnReequilibrageChangeLeSiteDeRattachement(): void
    {
        [$transfert, $exemplaire] = $this->transfertEnCours($this->centre, $this->talborjt, MotifTransfert::REEQUILIBRAGE);

        self::service(TransfertService::class)->receptionner($transfert);

        $exemplaire = $this->relire($exemplaire);
        self::assertSame('Médiathèque Talborjt', $exemplaire->getSiteRattachement()->getNom());
        self::assertSame(StatutExemplaire::DISPONIBLE, $exemplaire->getStatut());
    }

    public function testUnTransfertNeSeReceptionneQuUneFois(): void
    {
        [$transfert] = $this->transfertEnCours($this->talborjt, $this->centre, MotifTransfert::RETOUR_SITE_ORIGINE);
        self::service(TransfertService::class)->receptionner($transfert);

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Ce transfert a déjà été réceptionné le 01/12/2026 à 10:00.');
        self::service(TransfertService::class)->receptionner($transfert);
    }

    /**
     * Exemplaire rattaché au Centre, en route de $depart vers $arrivee.
     *
     * @return array{Transfert, Exemplaire}
     */
    private function transfertEnCours(Site $depart, Site $arrivee, MotifTransfert $motif): array
    {
        $exemplaire = $this->exemplaire(site: $this->centre, attributs: ['statut' => StatutExemplaire::EN_TRANSIT]);
        $exemplaire->setSiteActuel($depart);
        $transfert = TransfertFactory::createOne([
            'exemplaire' => $exemplaire, 'siteDepart' => $depart, 'siteArrivee' => $arrivee,
            'motif' => $motif, 'envoyeLe' => new \DateTimeImmutable('2026-11-28 09:00'),
        ]);
        $this->em()->flush();

        return [$transfert, $exemplaire];
    }
}
