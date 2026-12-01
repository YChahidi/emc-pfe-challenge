<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Adherent;
use App\Entity\Exemplaire;
use App\Entity\Penalite;
use App\Entity\Pret;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Enum\MotifTransfert;
use App\Enum\StatutExemplaire;
use App\Enum\StatutReservation;
use App\Enum\TypePenalite;
use App\Factory\AdherentFactory;
use App\Factory\EditionFactory;
use App\Factory\ExemplaireFactory;
use App\Factory\FormuleFactory;
use App\Factory\OeuvreFactory;
use App\Factory\PretFactory;
use App\Factory\ReservationFactory;
use App\Factory\SiteFactory;
use App\Factory\TransfertFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Parcours du guichet par les formulaires de la page (jetons CSRF compris). */
final class GuichetTest extends WebTestCase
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
            'numeroCarte' => 'AGA-00001', 'prenom' => 'Salma', 'nom' => 'Amrani',
            'formule' => FormuleFactory::createOne(['nom' => 'Standard', 'maxPrets' => 3, 'dureePretJours' => 21, 'maxProlongations' => 1]),
            'finAbonnement' => new \DateTimeImmutable('+1 year'),
        ]);
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_BIBLIOTHECAIRE']]));
    }

    public function testEmprunterDepuisLeGuichet(): void
    {
        $exemplaire = $this->exemplaire('EX-000001', 'Le Pain nu');

        $this->soumettre('Enregistrer le prêt', ['carte' => 'aga-00001', 'code' => ' ex-000001 ']);

        self::assertSelectorTextContains('.alerte--succes', 'Prêt enregistré : « Le Pain nu » (EX-000001) pour Salma Amrani, à rendre le '.(new \DateTimeImmutable('+21 days'))->format('d/m/Y').'.');
        self::assertSame(StatutExemplaire::EMPRUNTE, $this->relire($exemplaire)->getStatut());
        self::assertSelectorTextContains('#titre-fiche', 'Salma Amrani', 'La fiche de l\'adhérent reste affichée');
    }

    public function testUnRefusMetierEstAfficheTelQuel(): void
    {
        $this->adherent->setFinAbonnement(new \DateTimeImmutable('2026-01-15'));
        $this->em()->flush();
        $this->exemplaire('EX-000001');

        $this->soumettre('Enregistrer le prêt', ['carte' => 'AGA-00001', 'code' => 'EX-000001']);

        self::assertSelectorTextContains('.alerte--erreur', "L'abonnement de Salma Amrani a expiré le 15/01/2026 : renouvelez-le pour emprunter ou réserver.");
        self::assertSame(0, $this->em()->getRepository(Pret::class)->count([]));
    }

    public function testCodeBarreOuCarteInconnus(): void
    {
        $this->soumettre('Enregistrer le prêt', ['carte' => 'AGA-99999', 'code' => 'EX-000001']);
        self::assertSelectorCount(1, '.alerte--erreur', 'Un seul message : la carte');
        self::assertSelectorTextContains('.alerte--erreur', 'Aucun adhérent avec la carte « AGA-99999 ».');

        $this->soumettre('Enregistrer le retour', ['code' => 'XYZ']);
        self::assertSelectorTextContains('.alerte--erreur', 'Aucun exemplaire avec le code-barres « XYZ ».');
    }

    public function testRendreEnRetardAvecUnReservantAfficheLaPenaliteEtLaConsigne(): void
    {
        $exemplaire = $this->exemplaire('EX-000001', 'Persepolis');
        $this->pret($exemplaire, ilYaJours: 31);
        $reservant = AdherentFactory::createOne(['prenom' => 'Omar', 'nom' => 'Tazi', 'numeroCarte' => 'AGA-00002']);
        ReservationFactory::createOne(['adherent' => $reservant, 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->centre]);

        $this->soumettre('Enregistrer le retour', ['code' => 'EX-000001']);

        $message = $this->client->getCrawler()->filter('.alerte--succes')->text();
        self::assertStringContainsString('Retour enregistré : « Persepolis » (EX-000001) (Salma Amrani).', $message);
        self::assertStringContainsString('Pénalité de retard : 5,00 MAD.', $message);
        self::assertStringContainsString('À mettre de côté pour Omar Tazi (carte AGA-00002), à retirer avant le '.(new \DateTimeImmutable('+7 days'))->format('d/m/Y').'.', $message);
    }

    public function testRendreSurLeSiteDuPosteDeclencheLeRetourAuSiteDOrigine(): void
    {
        $exemplaire = $this->exemplaire('EX-000001');
        $this->pret($exemplaire);
        $this->client->request('GET', '/guichet');
        $this->client->submitForm('Changer', ['site' => (string) $this->talborjt->getId()]);

        $this->soumettre('Enregistrer le retour', ['code' => 'EX-000001']);

        self::assertSelectorTextContains('.alerte--succes', 'À envoyer à Médiathèque Centre (retour au site d\'origine).');
        self::assertSame('Médiathèque Talborjt', $this->relire($exemplaire)->getSiteActuel()->getNom());
    }

    public function testRendreEtProlongerDepuisLaFicheAdherent(): void
    {
        $this->pret($this->exemplaire('EX-000001', 'Samarcande'));
        $this->pret($this->exemplaire('EX-000002', 'Germinal'));

        $crawler = $this->client->request('GET', '/guichet?carte=AGA-00001');
        self::assertSelectorTextContains('section[aria-labelledby="titre-fiche"]', 'Standard');
        $this->client->submit($crawler->filter('tr:contains("Samarcande")')->selectButton('Prolonger')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alerte--succes', 'Prêt prolongé : « Samarcande » (EX-000001)');

        $this->client->submit($this->client->getCrawler()->filter('tr:contains("Germinal")')->selectButton('Rendre')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alerte--succes', 'Retour enregistré : « Germinal »');
        self::assertSelectorTextContains('#titre-fiche', 'Salma Amrani', 'On reste sur la fiche de l\'adhérent');
    }

    public function testDeclarerUnePerte(): void
    {
        $this->pret($this->exemplaire('EX-000001', 'Maus', '120.00'));

        $this->soumettre('Déclarer perdu', ['code' => 'EX-000001']);

        self::assertSelectorTextContains('.alerte--succes', 'Perte déclarée : « Maus » (EX-000001). Pénalité de 120,00 MAD (prix de remplacement) pour Salma Amrani.');
    }

    public function testDeclarerUneDegradationAvecUnMontantInvalidePuisValide(): void
    {
        $exemplaire = $this->exemplaire('EX-000001', 'Maus', '80.00');
        $this->pret($exemplaire);

        $this->soumettre('Déclarer une dégradation', ['code' => 'EX-000001', 'montant' => '500']);
        self::assertSelectorTextContains('.alerte--erreur', 'ne pas dépasser le prix de remplacement de EX-000001 (80,00 MAD)');

        $this->soumettre('Déclarer une dégradation', ['code' => 'EX-000001', 'montant' => '25,50']);
        self::assertSelectorTextContains('.alerte--succes', 'pénalité de 25,50 MAD pour Salma Amrani ; exemplaire noté abîmé.');
        self::assertSame(TypePenalite::DEGRADATION, $this->em()->getRepository(Penalite::class)->findOneBy([])->getType());
    }

    public function testReceptionnerUnTransfert(): void
    {
        $exemplaire = $this->exemplaire('EX-000001', 'Adam', site: $this->centre);
        $exemplaire->setStatut(StatutExemplaire::EN_TRANSIT);
        TransfertFactory::createOne(['exemplaire' => $exemplaire, 'siteDepart' => $this->centre, 'siteArrivee' => $this->talborjt, 'motif' => MotifTransfert::RESERVATION]);
        ReservationFactory::createOne(['adherent' => $this->adherent, 'oeuvre' => $exemplaire->getEdition()->getOeuvre(), 'siteRetrait' => $this->talborjt, 'exemplaire' => $exemplaire]);
        $this->em()->flush();

        $crawler = $this->client->request('GET', '/guichet');
        self::assertSelectorTextContains('#titre-transferts', 'Transferts en cours (1)');
        $this->client->submit($crawler->selectButton('Réceptionner')->form());
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alerte--succes', 'Transfert réceptionné à Médiathèque Talborjt : « Adam » (EX-000001). À mettre de côté pour Salma Amrani');
        self::assertSame(StatutReservation::A_RETIRER, $this->em()->getRepository(Reservation::class)->findOneBy([])->getStatut());
    }

    // ——— Outils ———

    /** @param array<string, string> $valeurs */
    private function soumettre(string $bouton, array $valeurs): void
    {
        $this->client->request('GET', '/guichet');
        $this->client->submitForm($bouton, $valeurs);
        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
    }

    private function exemplaire(string $code, string $titre = 'Le Pain nu', string $prix = '80.00', ?Site $site = null): Exemplaire
    {
        return ExemplaireFactory::createOne([
            'codeBarre' => $code,
            'edition' => EditionFactory::createOne(['oeuvre' => OeuvreFactory::createOne(['titre' => $titre])]),
            'siteRattachement' => $site ?? $this->centre,
            'prixRemplacement' => $prix,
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

    private function relire(Exemplaire $exemplaire): Exemplaire
    {
        $this->em()->clear();

        return $this->em()->find(Exemplaire::class, $exemplaire->getId());
    }
}
