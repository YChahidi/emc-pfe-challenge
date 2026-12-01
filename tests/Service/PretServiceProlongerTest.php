<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\StatutExemplaire;
use App\Exception\RegleMetierException;
use App\Factory\ReservationFactory;
use App\Service\PretService;

final class PretServiceProlongerTest extends ServiceTestCase
{
    public function testLaProlongationRepousseLEcheanceDUneDureeDePret(): void
    {
        $pret = $this->pretEnCours($this->adherent(), $this->exemplaire(), ilYaJours: 15); // échéance 07/12

        self::service(PretService::class)->prolonger($pret);

        $pret = $this->relire($pret);
        self::assertSame('2026-12-28', $pret->getEcheance()->format('Y-m-d'), '07/12 + 21 jours');
        self::assertSame(1, $pret->getNbProlongations());
    }

    public function testOnPeutProlongerLeJourDeLEcheance(): void
    {
        $pret = $this->pretEnCours($this->adherent(), $this->exemplaire(), ilYaJours: 21);

        self::service(PretService::class)->prolonger($pret);

        self::assertSame(1, $this->relire($pret)->getNbProlongations());
    }

    public function testRefuseeSiLePretEstEnRetard(): void
    {
        $pret = $this->pretEnCours($this->adherent(), $this->exemplaire(), ilYaJours: 24); // 3 jours de retard

        $this->expectExceptionObject(RegleMetierException::prolongationPretEnRetard($pret, 3));
        self::service(PretService::class)->prolonger($pret);
    }

    public function testRefuseeQuandLeMaximumDeLaFormuleEstAtteint(): void
    {
        $pret = $this->pretEnCours($this->adherent(), $this->exemplaire());
        self::service(PretService::class)->prolonger($pret); // 1 prolongation : maximum de Standard

        $this->expectExceptionObject(RegleMetierException::prolongationMaximumAtteint($pret));
        self::service(PretService::class)->prolonger($pret);
    }

    public function testRefuseeSiQuelquUnAttendLOeuvre(): void
    {
        $exemplaire = $this->exemplaire();
        $pret = $this->pretEnCours($this->adherent(), $exemplaire);
        ReservationFactory::createOne(['adherent' => $this->adherent(), 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->centre]);

        $this->expectExceptionObject(RegleMetierException::prolongationOeuvreReservee($exemplaire->getEdition()->getOeuvre()));
        self::service(PretService::class)->prolonger($pret);
    }

    public function testUneReservationDejaServieParUnAutreExemplaireNEmpechePasDeProlonger(): void
    {
        $oeuvre = $this->oeuvre();
        $exemplaire = $this->exemplaire($oeuvre);
        $pret = $this->pretEnCours($this->adherent(), $exemplaire);
        ReservationFactory::createOne([
            'adherent' => $this->adherent(), 'oeuvre' => $oeuvre, 'siteRetrait' => $this->centre,
            'exemplaire' => $this->exemplaire($oeuvre, attributs: ['statut' => StatutExemplaire::EN_TRANSIT]),
        ]);

        self::service(PretService::class)->prolonger($pret);

        self::assertSame(1, $this->relire($pret)->getNbProlongations());
    }

    public function testOnNeProlongePasUnPretRendu(): void
    {
        $exemplaire = $this->exemplaire();
        $pret = $this->pretEnCours($this->adherent(), $exemplaire);
        $pret->enregistrerRetour(new \DateTimeImmutable('2026-11-30 12:00'));
        $this->em()->flush();

        $this->expectExceptionObject(RegleMetierException::pretDejaClos($pret));
        self::service(PretService::class)->prolonger($pret);
    }
}
