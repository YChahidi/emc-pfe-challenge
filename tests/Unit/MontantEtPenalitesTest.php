<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Edition;
use App\Entity\Exemplaire;
use App\Entity\Oeuvre;
use App\Entity\Site;
use App\Enum\TypeOeuvre;
use App\Service\CalculPenalites;
use App\Service\Montant;
use App\Service\ReglesMetier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MontantEtPenalitesTest extends TestCase
{
    /** @return iterable<array{string, int}> */
    public static function montants(): iterable
    {
        yield ['12.50', 1250];
        yield ['12,5', 1250];
        yield ['0.05', 5];
        yield ['20', 2000];
        yield ['1 000.00', 100000];
    }

    #[DataProvider('montants')]
    public function testConversionEnCentimesSansFloat(string $saisi, int $centimes): void
    {
        self::assertSame($centimes, Montant::enCentimes($saisi));
    }

    public function testFormatsDeSortie(): void
    {
        self::assertSame('7.05', Montant::depuisCentimes(705));
        self::assertSame('0.00', Montant::depuisCentimes(0));
        self::assertSame('27,00', Montant::affichage('27'));
    }

    public function testUnMontantInvalideEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Montant::enCentimes('12.345');
    }

    /** @return iterable<string, array{int, string, string}> */
    public static function retards(): iterable
    {
        yield 'aucun retard' => [0, '80.00', '0.00'];
        yield '1 jour' => [1, '80.00', '0.50'];
        yield '15 jours' => [15, '80.00', '7.50'];
        yield 'plafond atteint' => [500, '80.00', '80.00'];
        yield 'plafond pile' => [160, '80.00', '80.00'];
    }

    #[DataProvider('retards')]
    public function testPenaliteDeRetard(int $jours, string $prix, string $attendu): void
    {
        self::assertSame($attendu, $this->calcul()->retard($jours, $this->exemplaire($prix)));
    }

    public function testPenaliteDePerteEgaleAuPrixDeRemplacement(): void
    {
        self::assertSame('45.50', $this->calcul()->perte($this->exemplaire('45.5')));
    }

    private function calcul(): CalculPenalites
    {
        return new CalculPenalites(new ReglesMetier('0.50', '20.00', 7));
    }

    private function exemplaire(string $prix): Exemplaire
    {
        return new Exemplaire('EX-1', new Edition(new Oeuvre('X', TypeOeuvre::LIVRE)), new Site('Centre', 'adr'), $prix);
    }
}
