<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Adherent;
use App\Entity\Formule;
use App\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AdherentTest extends TestCase
{
    private static function adherent(string $finAbonnement = '2026-12-31', string $carte = 'C-0001'): Adherent
    {
        return new Adherent($carte, 'Alaoui', 'Sara', new Formule('Standard', 5, 21, 2, 3, '100.00'), new \DateTimeImmutable($finAbonnement));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function datesProvider(): iterable
    {
        yield 'avant la fin' => ['2026-12-01 10:00', true];
        yield 'dernier jour, en fin de journée' => ['2026-12-31 23:59', true];
        yield 'lendemain de la fin' => ['2027-01-01 00:00', false];
    }

    #[DataProvider('datesProvider')]
    public function testAbonnementActifJusquAuDernierJourInclus(string $date, bool $attendu): void
    {
        self::assertSame($attendu, self::adherent()->abonnementActifLe(new \DateTimeImmutable($date)));
    }

    public function testUnAdherentPeutExisterSansCompte(): void
    {
        self::assertNull(self::adherent()->getUser());
    }

    public function testLierUnCompteSynchroniseLesDeuxCotes(): void
    {
        $adherent = self::adherent();
        $user = (new User())->setEmail('sara@example.org');

        $adherent->setUser($user);
        self::assertSame($user, $adherent->getUser());
        self::assertSame($adherent, $user->getAdherent());

        $adherent->setUser(null);
        self::assertNull($adherent->getUser());
        self::assertNull($user->getAdherent());
    }

    public function testUnCompteNeSuitQuUnSeulAdherent(): void
    {
        $premier = self::adherent(carte: 'C-0001');
        $second = self::adherent(carte: 'C-0002');
        $user = (new User())->setEmail('sara@example.org');

        $premier->setUser($user);
        $second->setUser($user);

        self::assertNull($premier->getUser());
        self::assertSame($second, $user->getAdherent());
    }
}
