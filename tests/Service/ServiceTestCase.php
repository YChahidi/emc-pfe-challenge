<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Adherent;
use App\Entity\Exemplaire;
use App\Entity\Formule;
use App\Entity\Oeuvre;
use App\Entity\Pret;
use App\Entity\Site;
use App\Enum\StatutExemplaire;
use App\Factory\AdherentFactory;
use App\Factory\EditionFactory;
use App\Factory\ExemplaireFactory;
use App\Factory\FormuleFactory;
use App\Factory\OeuvreFactory;
use App\Factory\PretFactory;
use App\Factory\SiteFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Base des tests de services métier : vraie base de test, horloge figée au 01/12/2026 10:00,
 * deux sites et une formule Standard (3 prêts de 21 jours, 1 prolongation, 2 réservations).
 */
abstract class ServiceTestCase extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    protected const MAINTENANT = '2026-12-01 10:00:00';

    protected Site $centre;
    protected Site $talborjt;
    protected Formule $standard;

    protected function setUp(): void
    {
        self::bootKernel();
        self::mockTime(self::MAINTENANT);

        $this->centre = SiteFactory::createOne(['nom' => 'Médiathèque Centre']);
        $this->talborjt = SiteFactory::createOne(['nom' => 'Médiathèque Talborjt']);
        $this->standard = FormuleFactory::createOne([
            'nom' => 'Standard', 'maxPrets' => 3, 'dureePretJours' => 21,
            'maxProlongations' => 1, 'maxReservations' => 2, 'prixAnnuel' => '100.00',
        ]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    protected static function service(string $classe): object
    {
        return self::getContainer()->get($classe);
    }

    /** @param array<string, mixed> $attributs */
    protected function adherent(array $attributs = []): Adherent
    {
        return AdherentFactory::createOne($attributs + [
            'formule' => $this->standard,
            'finAbonnement' => new \DateTimeImmutable('2027-06-30'),
        ]);
    }

    protected function oeuvre(string $titre = 'Le Pain nu'): Oeuvre
    {
        return OeuvreFactory::createOne(['titre' => $titre]);
    }

    /** @param array<string, mixed> $attributs */
    protected function exemplaire(?Oeuvre $oeuvre = null, ?Site $site = null, array $attributs = []): Exemplaire
    {
        return ExemplaireFactory::createOne($attributs + [
            'edition' => EditionFactory::createOne(['oeuvre' => $oeuvre ?? $this->oeuvre()]),
            'siteRattachement' => $site ?? $this->centre,
            'prixRemplacement' => '80.00',
        ]);
    }

    /** Prêt en cours créé directement (sans passer par le service), commencé il y a $ilYaJours jours. */
    protected function pretEnCours(Adherent $adherent, Exemplaire $exemplaire, int $ilYaJours = 5, int $duree = 21): Pret
    {
        $debut = (new \DateTimeImmutable(self::MAINTENANT))->modify("-$ilYaJours days");
        $exemplaire->setStatut(StatutExemplaire::EMPRUNTE);

        return PretFactory::createOne([
            'adherent' => $adherent,
            'exemplaire' => $exemplaire,
            'debut' => $debut,
            'echeance' => $debut->setTime(0, 0)->modify("+$duree days"),
        ]);
    }

    protected function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /** Relit l'entité depuis la base (vide le cache de l'EntityManager). */
    protected function relire(object $entite): object
    {
        $this->em()->clear();
        $id = $entite->getId();

        return $this->em()->find($entite::class, $id);
    }
}
