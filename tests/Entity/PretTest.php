<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Adherent;
use App\Entity\Edition;
use App\Entity\Exemplaire;
use App\Entity\Formule;
use App\Entity\Oeuvre;
use App\Entity\Pret;
use App\Entity\Site;
use App\Enum\TypeOeuvre;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PretTest extends TestCase
{
    private static function pret(string $echeance = '2026-12-15'): Pret
    {
        $formule = new Formule('Standard', 5, 21, 2, 3, '100.00');
        $adherent = new Adherent('C-0001', 'Alaoui', 'Sara', $formule, new \DateTimeImmutable('2027-06-30'));
        $exemplaire = new Exemplaire('EX-1', new Edition(new Oeuvre('X', TypeOeuvre::LIVRE)), new Site('Centre', 'adr'), '15.00');

        return new Pret($adherent, $exemplaire, new \DateTimeImmutable('2026-11-24 14:00'), new \DateTimeImmutable($echeance));
    }

    /** @return iterable<string, array{string, int}> */
    public static function retardProvider(): iterable
    {
        yield 'avant l\'échéance' => ['2026-12-10 09:00', 0];
        yield 'le jour de l\'échéance, en fin de journée' => ['2026-12-15 23:59', 0];
        yield 'lendemain de l\'échéance' => ['2026-12-16 08:00', 1];
        yield 'dix jours après' => ['2026-12-25 12:00', 10];
    }

    #[DataProvider('retardProvider')]
    public function testJoursDeRetardSurUnPretEnCours(string $date, int $attendu): void
    {
        $pret = self::pret();

        self::assertSame($attendu, $pret->joursDeRetardLe(new \DateTimeImmutable($date)));
        self::assertSame($attendu > 0, $pret->estEnRetardLe(new \DateTimeImmutable($date)));
    }

    public function testLeRetardDUnPretRenduEstFigeALaDateDeRetour(): void
    {
        $pret = self::pret()->enregistrerRetour(new \DateTimeImmutable('2026-12-18 10:00'));

        self::assertFalse($pret->estEnCours());
        self::assertSame(3, $pret->joursDeRetardLe(new \DateTimeImmutable('2027-03-01')));
    }

    public function testOnNePeutPasRendreDeuxFoisLeMemePret(): void
    {
        $pret = self::pret()->enregistrerRetour(new \DateTimeImmutable('2026-12-10'));

        $this->expectException(\LogicException::class);
        $pret->enregistrerRetour(new \DateTimeImmutable('2026-12-11'));
    }

    public function testProlongerRepousseLEcheanceEtIncrementeLeCompteur(): void
    {
        $pret = self::pret()->prolonger(new \DateTimeImmutable('2027-01-05'));

        self::assertSame('2027-01-05', $pret->getEcheance()->format('Y-m-d'));
        self::assertSame(1, $pret->getNbProlongations());
    }

    public function testUneProlongationDoitRepousserLEcheance(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::pret()->prolonger(new \DateTimeImmutable('2026-12-15'));
    }

    public function testOnNeProlongePasUnPretRendu(): void
    {
        $pret = self::pret()->enregistrerRetour(new \DateTimeImmutable('2026-12-10'));

        $this->expectException(\LogicException::class);
        $pret->prolonger(new \DateTimeImmutable('2027-01-05'));
    }
}
