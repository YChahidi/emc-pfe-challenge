<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Enum\RoleContribution;
use App\Enum\StatutExemplaire;
use App\Enum\TypeOeuvre;
use App\Factory\ContributeurFactory;
use App\Factory\EditionFactory;
use App\Factory\ExemplaireFactory;
use App\Factory\OeuvreFactory;
use App\Factory\ReservationFactory;
use App\Factory\SiteFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogueTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();

        $centre = SiteFactory::createOne(['nom' => 'Médiathèque Centre']);
        $talborjt = SiteFactory::createOne(['nom' => 'Médiathèque Talborjt']);
        $painNu = OeuvreFactory::createOne(['titre' => 'Le Pain nu', 'type' => TypeOeuvre::LIVRE]);
        $edition = EditionFactory::createOne(['oeuvre' => $painNu, 'isbn' => '9782020123456', 'editeur' => 'Points', 'annee' => 1997]);
        $edition->ajouterContributeur(ContributeurFactory::createOne(['nom' => 'Choukri', 'prenom' => 'Mohamed']), RoleContribution::AUTEUR);
        $edition->ajouterContributeur(ContributeurFactory::createOne(['nom' => 'Ben Jelloun', 'prenom' => 'Tahar']), RoleContribution::TRADUCTEUR);
        ExemplaireFactory::createOne(['edition' => $edition, 'siteRattachement' => $centre]);
        ExemplaireFactory::createOne(['edition' => $edition, 'siteRattachement' => $centre, 'statut' => StatutExemplaire::EMPRUNTE]);
        ExemplaireFactory::createOne(['edition' => $edition, 'siteRattachement' => $talborjt, 'statut' => StatutExemplaire::EMPRUNTE]);
        ExemplaireFactory::createOne(['edition' => $edition, 'siteRattachement' => $talborjt, 'statut' => StatutExemplaire::PERDU]);

        $persepolis = OeuvreFactory::createOne(['titre' => 'Persepolis', 'type' => TypeOeuvre::BD]);
        $bd = EditionFactory::createOne(['oeuvre' => $persepolis, 'isbn' => '9782844143201']);
        $bd->ajouterContributeur(ContributeurFactory::createOne(['nom' => 'Satrapi', 'prenom' => 'Marjane']), RoleContribution::AUTEUR);
        ExemplaireFactory::createOne(['edition' => $bd, 'siteRattachement' => $talborjt, 'statut' => StatutExemplaire::EMPRUNTE]);
        ReservationFactory::createMany(2, ['oeuvre' => $persepolis, 'siteRetrait' => $centre]);
        self::getContainer()->get('doctrine')->getManager()->flush();
    }

    public function testLeCatalogueEstPublic(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Catalogue');
        self::assertSelectorCount(2, '.resultat');
    }

    /** @return iterable<string, array{array<string, string>, list<string>}> */
    public static function recherches(): iterable
    {
        yield 'titre partiel' => [['q' => 'pain'], ['Le Pain nu']];
        yield 'auteur, sans accent ni majuscule' => [['q' => 'satrapi'], ['Persepolis']];
        yield 'prénom et nom' => [['q' => 'Mohamed Choukri'], ['Le Pain nu']];
        yield 'traducteur' => [['q' => 'Ben Jelloun', 'champ' => 'auteur'], ['Le Pain nu']];
        yield 'ISBN avec tirets' => [['q' => '978-2-02-012345-6'], ['Le Pain nu']];
        yield 'ISBN dans le champ ISBN' => [['q' => '9782844143201', 'champ' => 'isbn'], ['Persepolis']];
        yield 'titre ne cherche pas les auteurs' => [['q' => 'Satrapi', 'champ' => 'titre'], []];
        yield 'filtre par type' => [['type' => 'BD'], ['Persepolis']];
        yield 'texte et type incompatibles' => [['q' => 'pain', 'type' => 'DVD'], []];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('recherches')]
    public function testRecherche(array $criteres, array $titresAttendus): void
    {
        $crawler = $this->client->request('GET', '/?'.http_build_query($criteres));

        self::assertResponseIsSuccessful();
        self::assertSame($titresAttendus, $crawler->filter('.resultat h3')->each(static fn ($h) => $h->text()));
    }

    public function testLaListeIndiqueLesExemplairesEnRayonParSite(): void
    {
        $crawler = $this->client->request('GET', '/?q=pain');

        self::assertSame('Centre : 1', $crawler->filter('.resultat .badge--succes')->text());
    }

    public function testLaFicheMontreEditionsDisponibiliteParSiteEtFileDAttente(): void
    {
        $crawler = $this->client->request('GET', '/?q=pain');
        $crawler = $this->client->click($crawler->selectLink('Le Pain nu')->link());

        self::assertResponseIsSuccessful();
        $lignes = $crawler->filter('#titre-dispo + .tableau tbody tr')->each(static fn ($tr) => preg_replace('/\s+/', ' ', trim($tr->text())));
        self::assertSame(['Médiathèque Centre 1 2', 'Médiathèque Talborjt 0 1'], $lignes, 'Le perdu n\'est pas compté');
        self::assertSelectorTextContains('body', 'Mohamed Choukri');
        self::assertSelectorTextContains('body', 'Tahar Ben Jelloun');
        self::assertSelectorTextContains('body', '9782020123456');

        $crawler = $this->client->request('GET', '/?q=persepolis');
        $this->client->click($crawler->selectLink('Persepolis')->link());
        self::assertSelectorTextContains('body', '2 réservations en attente');
    }

    public function testUneOeuvreInconnueRepond404(): void
    {
        $this->client->request('GET', '/oeuvres/999999');

        self::assertResponseStatusCodeSame(404);
    }

    public function testPagination(): void
    {
        OeuvreFactory::createMany(25, ['type' => TypeOeuvre::DVD]);

        $crawler = $this->client->request('GET', '/?type=DVD');
        self::assertSelectorCount(20, '.resultat');
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 2');

        $this->client->click($crawler->selectLink('Suivante →')->link());
        self::assertSelectorCount(5, '.resultat');
    }
}
