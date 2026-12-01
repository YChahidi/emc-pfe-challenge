<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exemplaire;
use App\Entity\User;
use App\Enum\StatutExemplaire;
use App\Factory\AdherentFactory;
use App\Factory\ContributeurFactory;
use App\Factory\EditionFactory;
use App\Factory\ExemplaireFactory;
use App\Factory\PenaliteFactory;
use App\Factory\PretFactory;
use App\Factory\ReservationFactory;
use App\Factory\SiteFactory;
use App\Factory\TransfertFactory;
use App\Factory\UserFactory;
use App\Enum\RoleContribution;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class BackOfficeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testUnVisiteurAnonymeEstRenvoyeVersLaConnexion(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('/login');
    }

    public function testUnBibliothecairePeutSeConnecterParLeFormulaireEtArriveSurLeBackOffice(): void
    {
        UserFactory::createOne(['email' => 'biblio@demo.ma', 'password' => 'biblio123', 'roles' => ['ROLE_BIBLIOTHECAIRE']]);

        $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Se connecter', ['_username' => 'biblio@demo.ma', '_password' => 'biblio123']);

        self::assertResponseRedirects('/apres-connexion');
        $this->client->followRedirect();
        self::assertResponseRedirects('/guichet');
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Prêts en retard');
    }

    public function testLeTableauDeBordDistingueReservationsEnFileEtEnTransit(): void
    {
        $centre = SiteFactory::createOne();
        $annexe = SiteFactory::createOne();
        $exemplaire = ExemplaireFactory::createOne(['siteRattachement' => $centre]);
        $oeuvre = $exemplaire->getEdition()->getOeuvre();
        ReservationFactory::createMany(2, ['oeuvre' => $oeuvre, 'siteRetrait' => $centre]);
        ReservationFactory::createOne(['oeuvre' => $oeuvre, 'siteRetrait' => $annexe, 'exemplaire' => $exemplaire]);
        $this->connecterBibliothecaire();

        $this->client->request('GET', '/admin');

        $texte = preg_replace('/\s+/', ' ', $this->client->getCrawler()->filter('body')->text());
        self::assertStringContainsString('Réservations en file 2', $texte);
        self::assertStringContainsString('Réservations en transit 1', $texte);
    }

    public function testUnMauvaisMotDePasseEstRefuse(): void
    {
        UserFactory::createOne(['email' => 'biblio@demo.ma', 'password' => 'biblio123', 'roles' => ['ROLE_BIBLIOTHECAIRE']]);

        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['_username' => 'biblio@demo.ma', '_password' => 'faux']);
        $this->client->followRedirect();

        self::assertSelectorExists('.alert-danger');
        self::assertNull($this->client->getContainer()->get('security.token_storage')->getToken());
    }

    public function testUnAdherentNAPasAccesAuBackOffice(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => []]));
        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testUnAdministrateurHeriteDesDroitsDuBibliothecaire(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
    }

    /** @return iterable<string, array{string}> */
    public static function pagesDeListe(): iterable
    {
        foreach (['oeuvre', 'edition', 'exemplaire', 'contributeur', 'contribution', 'adherent', 'formule', 'pret', 'reservation', 'penalite', 'transfert', 'site'] as $entite) {
            yield $entite => ["/admin/$entite"];
        }
    }

    #[DataProvider('pagesDeListe')]
    public function testChaquePageDeListeSAffichePourUnBibliothecaire(string $url): void
    {
        $this->creerJeuDeDonnees();
        $this->connecterBibliothecaire();

        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('table.datagrid tbody tr');
    }

    public function testLeStatutDUnExemplaireNEstPasModifiableDansLeFormulaire(): void
    {
        $exemplaire = ExemplaireFactory::createOne();
        $this->connecterBibliothecaire();

        $crawler = $this->client->request('GET', "/admin/exemplaire/{$exemplaire->getId()}/edit");

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[name="Exemplaire[statut]"]'), 'Le statut ne doit pas être éditable');
        self::assertCount(0, $crawler->filter('[name="Exemplaire[siteActuel]"]'), 'Le site actuel ne doit pas être éditable');
        self::assertNotNull($crawler->filter('[name="Exemplaire[codeBarre]"]')->attr('disabled'), 'Le code-barres est figé');
    }

    public function testCreerUnExemplaireParLeFormulaireAppelleLeConstructeur(): void
    {
        $edition = EditionFactory::createOne();
        $site = SiteFactory::createOne();
        $this->connecterBibliothecaire();

        $crawler = $this->client->request('GET', '/admin/exemplaire/new');
        // L'édition est en autocomplétion (options chargées en AJAX) : on soumet l'id sans validation côté crawler.
        $formulaire = $crawler->selectButton('Créer')->form()->disableValidation();
        $this->client->submit($formulaire, [
            'Exemplaire[codeBarre]' => 'EX-TEST-1',
            'Exemplaire[edition][autocomplete]' => (string) $edition->getId(),
            'Exemplaire[siteRattachement]' => (string) $site->getId(),
            'Exemplaire[prixRemplacement]' => '45,50',
        ]);

        self::assertResponseRedirects();
        $cree = $this->entityManager()->getRepository(Exemplaire::class)->findOneBy(['codeBarre' => 'EX-TEST-1']);
        self::assertNotNull($cree);
        self::assertSame(StatutExemplaire::DISPONIBLE, $cree->getStatut());
        self::assertSame($site->getId(), $cree->getSiteActuel()->getId());
        self::assertSame('45.50', $cree->getPrixRemplacement());
    }

    public function testUnFormulaireDeCreationIncompletAfficheDesErreursSansPlanter(): void
    {
        $this->connecterBibliothecaire();

        $this->client->request('GET', '/admin/exemplaire/new');
        $this->client->submitForm('Créer', ['Exemplaire[codeBarre]' => 'EX-INCOMPLET']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.invalid-feedback, .form-error-message');
        self::assertNull($this->entityManager()->getRepository(Exemplaire::class)->findOneBy(['codeBarre' => 'EX-INCOMPLET']));
    }

    /** Régression : la colonne « Payée » affichait « Inaccessible » (accesseur estPayee() non reconnu par PropertyAccess). */
    public function testLaColonnePayeeDesPenalitesAfficheOuiOuNon(): void
    {
        PenaliteFactory::createOne(['payee' => true]);
        PenaliteFactory::createOne(['payee' => false]);
        $this->connecterBibliothecaire();

        $crawler = $this->client->request('GET', '/admin/penalite');

        self::assertResponseIsSuccessful();
        $colonne = $crawler->filter('td[data-column="payee"]')->each(static fn ($td) => trim($td->text()));
        self::assertCount(2, $colonne);
        self::assertStringNotContainsStringIgnoringCase('inaccessible', implode(' ', $colonne));
        self::assertEqualsCanonicalizing(['Oui', 'Non'], $colonne);
    }

    public function testLesPretsSontEnLectureSeule(): void
    {
        $this->connecterBibliothecaire();

        $this->client->request('GET', '/admin/pret/new');

        self::assertResponseStatusCodeSame(403);
    }

    private function connecterBibliothecaire(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_BIBLIOTHECAIRE']]));
    }

    private function creerJeuDeDonnees(): void
    {
        $centre = SiteFactory::createOne();
        $annexe = SiteFactory::createOne();
        $exemplaire = ExemplaireFactory::createOne(['siteRattachement' => $centre]);
        $exemplaire->getEdition()->ajouterContributeur(ContributeurFactory::createOne(), RoleContribution::AUTEUR);
        $adherent = AdherentFactory::createOne(['user' => null]);
        $pret = PretFactory::createOne(['adherent' => $adherent, 'exemplaire' => $exemplaire]);
        ReservationFactory::createOne(['adherent' => $adherent, 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $annexe]);
        PenaliteFactory::createOne(['adherent' => $adherent, 'pret' => $pret]);
        TransfertFactory::createOne(['exemplaire' => $exemplaire, 'siteDepart' => $centre, 'siteArrivee' => $annexe]);
        // Historique : valeurs renseignées (retour, réception) en plus des valeurs vides.
        PretFactory::createOne(['adherent' => $adherent, 'exemplaire' => $exemplaire, 'debut' => new \DateTimeImmutable('-60 days'), 'echeance' => new \DateTimeImmutable('-39 days'), 'retour' => new \DateTimeImmutable('-40 days')]);
        TransfertFactory::createOne(['exemplaire' => $exemplaire, 'siteDepart' => $annexe, 'siteArrivee' => $centre, 'envoyeLe' => new \DateTimeImmutable('-30 days'), 'recuLe' => new \DateTimeImmutable('-29 days')]);
        $this->entityManager()->flush();
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
