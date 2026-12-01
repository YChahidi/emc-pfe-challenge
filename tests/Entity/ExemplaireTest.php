<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Edition;
use App\Entity\Exemplaire;
use App\Entity\Oeuvre;
use App\Entity\Site;
use App\Enum\EtatExemplaire;
use App\Enum\StatutExemplaire;
use App\Enum\TypeOeuvre;
use PHPUnit\Framework\TestCase;

final class ExemplaireTest extends TestCase
{
    public function testUnNouvelExemplaireEstDisponibleEnBonEtatSurSonSiteDeRattachement(): void
    {
        $centre = new Site('Centre', '1 rue Principale');
        $edition = new Edition(new Oeuvre("L'Étranger", TypeOeuvre::LIVRE));

        $exemplaire = new Exemplaire('EX-000412', $edition, $centre, '12.50');

        self::assertSame(StatutExemplaire::DISPONIBLE, $exemplaire->getStatut());
        self::assertSame(EtatExemplaire::BON, $exemplaire->getEtat());
        self::assertSame($centre, $exemplaire->getSiteRattachement());
        self::assertSame($centre, $exemplaire->getSiteActuel());
        self::assertFalse($exemplaire->estHorsSiteRattachement());
        self::assertSame('12.50', $exemplaire->getPrixRemplacement());
        self::assertTrue($edition->getExemplaires()->contains($exemplaire));
    }

    public function testUnExemplaireDeplaceEstHorsDeSonSiteDeRattachement(): void
    {
        $centre = new Site('Centre', '1 rue Principale');
        $annexe = new Site('Annexe', '2 avenue Secondaire');
        $exemplaire = new Exemplaire('EX-1', new Edition(new Oeuvre('X', TypeOeuvre::DVD)), $centre, '20.00');

        $exemplaire->setSiteActuel($annexe);

        self::assertTrue($exemplaire->estHorsSiteRattachement());
    }
}
