<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Adherent;
use App\Entity\Exemplaire;
use App\Entity\Pret;
use App\Entity\Site;
use App\Enum\StatutExemplaire;
use App\Enum\StatutReservation;
use App\Factory\AdherentFactory;
use App\Factory\EditionFactory;
use App\Factory\ExemplaireFactory;
use App\Factory\FormuleFactory;
use App\Factory\OeuvreFactory;
use App\Factory\PenaliteFactory;
use App\Factory\PretFactory;
use App\Factory\ReservationFactory;
use App\Factory\SiteFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class EspaceAdherentTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private Site $centre;
    private Site $talborjt;
    private Adherent $adherent;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->centre = SiteFactory::createOne(['nom' => 'Médiathèque Centre']);
        $this->talborjt = SiteFactory::createOne(['nom' => 'Médiathèque Talborjt']);
        $this->adherent = AdherentFactory::createOne([
            'numeroCarte' => 'AGA-00001', 'prenom' => 'Salma', 'nom' => 'Amrani', 'user' => null,
            'formule' => FormuleFactory::createOne(['nom' => 'Standard', 'maxPrets' => 3, 'dureePretJours' => 21, 'maxProlongations' => 1, 'maxReservations' => 2]),
            'finAbonnement' => new \DateTimeImmutable('+1 year'),
        ]);
        $compte = UserFactory::createOne(['email' => 'adherent@demo.ma', 'roles' => []]);
        $this->adherent->setUser($compte);
        $this->em()->flush();
        $this->client->loginUser($compte);
    }

    public function testLeTableauDeBordMontrePretsRetardsReservationsEtPenalites(): void
    {
        $this->pret($this->exemplaire('Samarcande'), ilYaJours: 30); // 9 jours de retard
        $this->pret($this->exemplaire('Germinal'), ilYaJours: 2);
        ReservationFactory::createOne(['adherent' => $this->adherent, 'oeuvre' => OeuvreFactory::createOne(['titre' => 'Maus']), 'siteRetrait' => $this->talborjt]);
        PenaliteFactory::createOne(['adherent' => $this->adherent, 'montant' => '4.50']);

        $this->client->request('GET', '/mon-compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Bonjour Salma');
        self::assertSelectorTextContains('tr:contains("Samarcande")', '9 jours de retard');
        self::assertSelectorTextContains('tr:contains("Germinal")', (new \DateTimeImmutable('+19 days'))->format('d/m/Y'));
        self::assertSelectorTextContains('tr:contains("Maus")', 'En file d\'attente');
        self::assertSelectorTextContains('#titre-penalites + .tableau', '4,50 MAD');
        self::assertSelectorTextContains('.indicateurs', '4,50 MAD à régler');
    }

    public function testProlongerEnUnClic(): void
    {
        $pret = $this->pret($this->exemplaire('Germinal'), ilYaJours: 2);

        $crawler = $this->client->request('GET', '/mon-compte');
        $this->client->submit($crawler->filter('tr:contains("Germinal")')->selectButton('Prolonger')->form());

        self::assertResponseRedirects('/mon-compte', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alerte--succes', '« Germinal » est prolongé jusqu\'au '.(new \DateTimeImmutable('-2 days'))->setTime(0, 0)->modify('+42 days')->format('d/m/Y'));
        self::assertSame(1, $this->relire($pret)->getNbProlongations());
    }

    public function testUneProlongationRefuseeAfficheLeMotif(): void
    {
        $this->pret($this->exemplaire('Samarcande'), ilYaJours: 30);

        $crawler = $this->client->request('GET', '/mon-compte');
        $this->client->submit($crawler->selectButton('Prolonger')->form());
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alerte--erreur', 'Prolongation impossible : le prêt de');
        self::assertSelectorTextContains('.alerte--erreur', '9 jours de retard');
    }

    public function testAnnulerUneReservation(): void
    {
        $reservation = ReservationFactory::createOne(['adherent' => $this->adherent, 'oeuvre' => OeuvreFactory::createOne(['titre' => 'Maus']), 'siteRetrait' => $this->centre]);

        $crawler = $this->client->request('GET', '/mon-compte');
        $this->client->submit($crawler->selectButton('Annuler')->form());
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alerte--succes', 'Réservation de « Maus » annulée.');
        self::assertSame(StatutReservation::ANNULEE, $this->relire($reservation)->getStatut());
    }

    public function testReserverDepuisLaFicheAvecChoixDuSite(): void
    {
        $exemplaire = $this->exemplaire('Adam', $this->talborjt);
        $oeuvre = $exemplaire->getEdition()->getOeuvre();

        $crawler = $this->client->request('GET', "/oeuvres/{$oeuvre->getId()}");
        $this->client->submit($crawler->selectButton('Réserver')->form(['site' => (string) $this->centre->getId()]));
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alerte--succes', '« Adam » est réservé : un exemplaire est en route vers Médiathèque Centre');
        self::assertSelectorTextContains('tr:contains("Adam")', 'En route vers Médiathèque Centre');
        self::assertSame(StatutExemplaire::EN_TRANSIT, $this->relire($exemplaire)->getStatut());
    }

    public function testReserverUnDocumentDisponibleSurPlaceLeMetDeCote(): void
    {
        $oeuvre = $this->exemplaire('Adam', $this->centre)->getEdition()->getOeuvre();

        $crawler = $this->client->request('GET', "/oeuvres/{$oeuvre->getId()}");
        $this->client->submit($crawler->selectButton('Réserver')->form(['site' => (string) $this->centre->getId()]));
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alerte--succes', '« Adam » vous attend à Médiathèque Centre : à retirer avant le '.(new \DateTimeImmutable('+7 days'))->format('d/m/Y'));
    }

    public function testUneReservationRefuseeRevientSurLaFicheAvecLeMotif(): void
    {
        $exemplaire = $this->exemplaire('Germinal');
        $this->pret($exemplaire);
        $oeuvre = $exemplaire->getEdition()->getOeuvre();

        $crawler = $this->client->request('GET', "/oeuvres/{$oeuvre->getId()}");
        $this->client->submit($crawler->selectButton('Réserver')->form());

        self::assertResponseRedirects("/oeuvres/{$oeuvre->getId()}", 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alerte--erreur', 'Vous avez déjà « Germinal » en prêt : inutile de le réserver.');
    }

    public function testHistoriqueEtDetailDUnPret(): void
    {
        $pret = $this->pret($this->exemplaire('Le Pain nu'), ilYaJours: 60);
        $pret->enregistrerRetour(new \DateTimeImmutable('-30 days'));
        $this->em()->flush();

        $crawler = $this->client->request('GET', '/mon-compte/historique');
        self::assertSelectorTextContains('tr:contains("Le Pain nu")', 'rendu avec 9 j de retard');

        $this->client->click($crawler->selectLink('Le Pain nu')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.details', (new \DateTimeImmutable('-30 days'))->format('d/m/Y'));
    }

    public function testLeVisiteurAnonymeEstInviteASeConnecterPourReserver(): void
    {
        $oeuvre = $this->exemplaire('Adam')->getEdition()->getOeuvre();
        $this->client->getCookieJar()->clear();
        $this->client->restart();

        $this->client->request('GET', "/oeuvres/{$oeuvre->getId()}");

        self::assertSelectorNotExists('button:contains("Réserver")');
        self::assertSelectorTextContains('body', 'Connectez-vous pour réserver.');
    }

    public function testUnCompteSansFicheAdherentNAPasDEspace(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_BIBLIOTHECAIRE']]));

        $this->client->request('GET', '/mon-compte');

        self::assertResponseStatusCodeSame(403);
    }

    // ——— Outils ———

    private function exemplaire(string $titre, ?Site $site = null): Exemplaire
    {
        return ExemplaireFactory::createOne([
            'edition' => EditionFactory::createOne(['oeuvre' => OeuvreFactory::createOne(['titre' => $titre])]),
            'siteRattachement' => $site ?? $this->centre,
        ]);
    }

    private function pret(Exemplaire $exemplaire, int $ilYaJours = 5): Pret
    {
        $debut = new \DateTimeImmutable("-$ilYaJours days");
        $exemplaire->setStatut(StatutExemplaire::EMPRUNTE);

        return PretFactory::createOne(['adherent' => $this->adherent, 'exemplaire' => $exemplaire, 'debut' => $debut, 'echeance' => $debut->setTime(0, 0)->modify('+21 days')]);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * @template T of object
     *
     * @param T $entite
     *
     * @return T
     */
    private function relire(object $entite): object
    {
        $this->em()->clear();

        return $this->em()->find($entite::class, $entite->getId());
    }
}
