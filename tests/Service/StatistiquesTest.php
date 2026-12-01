<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Exemplaire;
use App\Enum\StatutExemplaire;
use App\Enum\TypeOeuvre;
use App\Factory\OeuvreFactory;
use App\Factory\PretFactory;
use App\Service\Statistiques;

/**
 * Période : novembre 2026. Fonds : A (livre, 2 ex. Centre), B (BD, 1 ex. Talborjt),
 * C (DVD, 1 ex. Centre, jamais emprunté), D (livre, 1 ex. perdu : hors fonds).
 */
final class StatistiquesTest extends ServiceTestCase
{
    private array $stats;

    protected function setUp(): void
    {
        parent::setUp();
        $a = OeuvreFactory::createOne(['titre' => 'A', 'type' => TypeOeuvre::LIVRE]);
        $b = OeuvreFactory::createOne(['titre' => 'B', 'type' => TypeOeuvre::BD]);
        $c = OeuvreFactory::createOne(['titre' => 'C', 'type' => TypeOeuvre::DVD]);
        $d = OeuvreFactory::createOne(['titre' => 'D', 'type' => TypeOeuvre::LIVRE]);
        $a1 = $this->exemplaire($a, $this->centre);
        $a2 = $this->exemplaire($a, $this->centre);
        $b1 = $this->exemplaire($b, $this->talborjt);
        $this->exemplaire($c, $this->centre);
        $d1 = $this->exemplaire($d, $this->centre, ['statut' => StatutExemplaire::PERDU]);

        $this->pretLe($a1, '2026-11-01 00:00'); // premier jour : inclus
        $this->pretLe($a1, '2026-11-15 10:00');
        $this->pretLe($a2, '2026-11-30 23:59'); // dernier jour : inclus
        $this->pretLe($a2, '2026-10-31 23:59'); // veille : exclu
        $this->pretLe($b1, '2026-11-05 10:00');
        $this->pretLe($b1, '2026-11-20 10:00');
        $this->pretLe($b1, '2026-12-01 00:00'); // lendemain : exclu
        $this->pretLe($d1, '2026-11-10 10:00'); // compte dans les prêts, pas dans le fonds

        $this->stats = self::service(Statistiques::class)->calculer(new \DateTimeImmutable('2026-11-01'), new \DateTimeImmutable('2026-11-30'));
    }

    public function testRotationParType(): void
    {
        self::assertSame([
            ['libelle' => 'Livre', 'prets' => 4, 'exemplaires' => 2, 'taux' => 2.0],
            ['libelle' => 'Bande dessinée', 'prets' => 2, 'exemplaires' => 1, 'taux' => 2.0],
            ['libelle' => 'DVD', 'prets' => 0, 'exemplaires' => 1, 'taux' => 0.0],
        ], $this->stats['parType']);
        self::assertSame(['prets' => 6, 'exemplaires' => 4, 'taux' => 1.5], $this->stats['total']);
    }

    public function testRotationParSiteDeRattachement(): void
    {
        self::assertSame([
            ['libelle' => 'Médiathèque Centre', 'prets' => 4, 'exemplaires' => 3, 'taux' => 1.33],
            ['libelle' => 'Médiathèque Talborjt', 'prets' => 2, 'exemplaires' => 1, 'taux' => 2.0],
        ], $this->stats['parSite']);
    }

    public function testLesPlusEmpruntes(): void
    {
        self::assertSame([['A', 3], ['B', 2], ['D', 1]], array_map(static fn ($o) => [$o['titre'], $o['nombre']], $this->stats['plusEmpruntes']));
    }

    public function testJamaisEmpruntesSurLaPeriode(): void
    {
        self::assertSame(1, $this->stats['jamaisEmpruntes']['total']);
        self::assertSame('C', $this->stats['jamaisEmpruntes']['oeuvres'][0]['titre'], 'D est perdu : hors fonds');
        self::assertSame(1, $this->stats['jamaisEmpruntes']['oeuvres'][0]['exemplaires']);
    }

    public function testUnePeriodeInverseeEstRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::service(Statistiques::class)->calculer(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-11-01'));
    }

    private function pretLe(Exemplaire $exemplaire, string $debut): void
    {
        $date = new \DateTimeImmutable($debut);
        PretFactory::createOne(['adherent' => $this->adherent(), 'exemplaire' => $exemplaire, 'debut' => $date, 'echeance' => $date->setTime(0, 0)->modify('+21 days'), 'retour' => $date->modify('+3 days')]);
    }
}
