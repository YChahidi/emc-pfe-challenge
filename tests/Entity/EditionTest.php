<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Contributeur;
use App\Entity\Edition;
use App\Entity\Oeuvre;
use App\Enum\RoleContribution;
use App\Enum\TypeOeuvre;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EditionTest extends TestCase
{
    public function testUneEditionEstRattacheeASonOeuvre(): void
    {
        $oeuvre = new Oeuvre("L'Étranger", TypeOeuvre::LIVRE);
        $edition = new Edition($oeuvre);

        self::assertSame($oeuvre, $edition->getOeuvre());
        self::assertTrue($oeuvre->getEditions()->contains($edition));
    }

    /** @return iterable<string, array{?string, ?string}> */
    public static function isbnProvider(): iterable
    {
        yield 'tirets' => ['978-2-07-036002-4', '9782070360024'];
        yield 'espaces' => ['978 2 07 036002 4', '9782070360024'];
        yield 'ISBN-10 avec x minuscule' => ['2-8104-0005-x', '281040005X'];
        yield 'chaîne vide' => ['', null];
        yield 'null' => [null, null];
    }

    #[DataProvider('isbnProvider')]
    public function testIsbnEstNormalise(?string $saisi, ?string $attendu): void
    {
        $edition = (new Edition(new Oeuvre('X', TypeOeuvre::LIVRE)))->setIsbn($saisi);

        self::assertSame($attendu, $edition->getIsbn());
    }

    public function testUnContributeurPeutAvoirPlusieursRolesMaisPasDeuxFoisLeMeme(): void
    {
        $edition = new Edition(new Oeuvre('Astérix le Gaulois', TypeOeuvre::BD));
        $uderzo = new Contributeur('Uderzo', 'Albert');

        $edition
            ->ajouterContributeur($uderzo, RoleContribution::AUTEUR)
            ->ajouterContributeur($uderzo, RoleContribution::ILLUSTRATEUR)
            ->ajouterContributeur($uderzo, RoleContribution::AUTEUR);

        self::assertCount(2, $edition->getContributions());
        self::assertSame([$uderzo], $edition->getContributeursParRole(RoleContribution::AUTEUR));
        self::assertSame([$uderzo], $edition->getContributeursParRole(RoleContribution::ILLUSTRATEUR));
        self::assertSame([], $edition->getContributeursParRole(RoleContribution::TRADUCTEUR));
    }
}
