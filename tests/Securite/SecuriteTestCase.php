<?php

declare(strict_types=1);

namespace App\Tests\Securite;

use App\Entity\Adherent;
use App\Entity\Pret;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\StatutExemplaire;
use App\Factory\AdherentFactory;
use App\Factory\ExemplaireFactory;
use App\Factory\FormuleFactory;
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

/**
 * Jeu de données commun aux tests de sécurité : deux adhérents avec compte, chacun un prêt
 * et une réservation ; un bibliothécaire ; un administrateur ; un transfert en cours.
 */
abstract class SecuriteTestCase extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    protected KernelBrowser $client;
    /** @var array<string, User> */
    protected array $comptes = [];
    /** @var array<string, int> identifiants à substituer dans les URL : {pret}, {reservation}, {oeuvre}… */
    protected array $ids = [];
    protected Pret $pretAutre;
    protected Reservation $reservationAutre;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $site = SiteFactory::createOne(['nom' => 'Médiathèque Centre']);
        $formule = FormuleFactory::createOne(['maxPrets' => 5, 'maxProlongations' => 2, 'maxReservations' => 5]);

        [$moi, $pret, $reservation] = $this->adherentAvecDossier('adherent@test.ma', $formule, $site);
        [, $this->pretAutre, $this->reservationAutre] = $this->adherentAvecDossier('autre@test.ma', $formule, $site);
        $this->comptes['adherent'] = $moi->getUser();
        $this->comptes['bibliothecaire'] = UserFactory::createOne(['email' => 'biblio@test.ma', 'roles' => ['ROLE_BIBLIOTHECAIRE']]);
        $this->comptes['admin'] = UserFactory::createOne(['email' => 'admin@test.ma', 'roles' => ['ROLE_ADMIN']]);

        $enRoute = ExemplaireFactory::createOne(['siteRattachement' => $site, 'statut' => StatutExemplaire::EN_TRANSIT]);
        $transfert = TransfertFactory::createOne(['exemplaire' => $enRoute, 'siteDepart' => SiteFactory::createOne(), 'siteArrivee' => $site]);
        $this->em()->flush();

        $this->ids = [
            '{pret}' => $pret->getId(),
            '{reservation}' => $reservation->getId(),
            '{oeuvre}' => $pret->getExemplaire()->getEdition()->getOeuvre()->getId(),
            '{transfert}' => $transfert->getId(),
            '{site}' => $site->getId(),
        ];
    }

    protected function url(string $modele): string
    {
        return strtr($modele, array_map('strval', $this->ids));
    }

    protected function connecter(?string $role): void
    {
        $this->client->getCookieJar()->clear();
        if (null !== $role) {
            $this->client->loginUser($this->comptes[$role]);
        }
    }

    /**
     * Jeton CSRF valide pour l'identifiant donné, dans la session du client connecté
     * (même si la page qui l'afficherait n'est pas accessible à cet utilisateur).
     */
    protected function jetonCsrf(string $id): string
    {
        $this->client->request('GET', '/');
        $session = $this->client->getRequest()->getSession();
        $session->set('_csrf/'.$id, 'jeton-de-test-'.$id);
        $session->save();

        return 'jeton-de-test-'.$id;
    }

    protected function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /** @return array{Adherent, Pret, Reservation} */
    private function adherentAvecDossier(string $email, $formule, $site): array
    {
        $adherent = AdherentFactory::createOne(['formule' => $formule, 'finAbonnement' => new \DateTimeImmutable('+1 year'), 'user' => null]);
        $adherent->setUser(UserFactory::createOne(['email' => $email, 'roles' => []]));
        $exemplaire = ExemplaireFactory::createOne(['siteRattachement' => $site, 'statut' => StatutExemplaire::EMPRUNTE]);
        $debut = new \DateTimeImmutable('-3 days');
        $pret = PretFactory::createOne(['adherent' => $adherent, 'exemplaire' => $exemplaire, 'debut' => $debut, 'echeance' => $debut->setTime(0, 0)->modify('+21 days')]);
        $reservation = ReservationFactory::createOne(['adherent' => $adherent, 'siteRetrait' => $site]);

        return [$adherent, $pret, $reservation];
    }
}
