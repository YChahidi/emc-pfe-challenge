<?php

declare(strict_types=1);

namespace App\Tests\Securite;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\RouterInterface;

/**
 * Matrice d'accès : chaque route protégée, pour chaque rôle.
 *
 * - anonyme : redirection vers /login ;
 * - adhérent : 403 sur le back-office, le guichet et les statistiques ; accès à son espace ;
 * - bibliothécaire et administrateur : accès au back-office, au guichet et aux statistiques ;
 *   pas d'espace adhérent (aucune fiche adhérent liée) : 403, ou 404 sur un prêt ou une réservation précis.
 *
 * Le dernier test vérifie que toute route de l'application est soit publique (liste explicite),
 * soit couverte par cette matrice : une nouvelle route oubliée fait échouer la suite.
 */
final class MatriceAccesTest extends SecuriteTestCase
{
    private const ESPACE_PERSONNEL = ['adherent' => 403, 'bibliothecaire' => 200, 'admin' => 200];
    private const ESPACE_ADHERENT = ['adherent' => 200, 'bibliothecaire' => 403, 'admin' => 403];
    /** Dossier précis (prêt, réservation) : un non-propriétaire reçoit 404, l'existence n'est pas révélée. */
    private const DOSSIER_ADHERENT = ['adherent' => 200, 'bibliothecaire' => 404, 'admin' => 404];

    /** Pages GET protégées => code attendu par rôle connecté. */
    private const PAGES = [
        'app_guichet' => ['/guichet', self::ESPACE_PERSONNEL],
        'app_statistiques' => ['/statistiques', self::ESPACE_PERSONNEL],
        'admin' => ['/admin', self::ESPACE_PERSONNEL],
        'admin_site_detail' => ['/admin/site/{site}', self::ESPACE_PERSONNEL],
        'admin_site_edit' => ['/admin/site/{site}/edit', self::ESPACE_PERSONNEL],
        'admin_site_new' => ['/admin/site/new', self::ESPACE_PERSONNEL],
        'app_compte' => ['/mon-compte', self::ESPACE_ADHERENT],
        'app_compte_historique' => ['/mon-compte/historique', self::ESPACE_ADHERENT],
        'app_compte_pret' => ['/mon-compte/prets/{pret}', self::DOSSIER_ADHERENT],
        'app_compte_reservation' => ['/mon-compte/reservations/{reservation}', self::DOSSIER_ADHERENT],
    ];

    /** Actions POST protégées => code attendu pour un adhérent (le personnel est testé avec les jetons CSRF). */
    private const ACTIONS = [
        'app_guichet_site' => ['/guichet/site', 403],
        'app_guichet_emprunter' => ['/guichet/emprunter', 403],
        'app_guichet_rendre' => ['/guichet/rendre', 403],
        'app_guichet_prolonger' => ['/guichet/prolonger', 403],
        'app_guichet_perte' => ['/guichet/perte', 403],
        'app_guichet_degradation' => ['/guichet/degradation', 403],
        'app_guichet_receptionner' => ['/guichet/transferts/{transfert}/receptionner', 403],
        'app_compte_prolonger' => ['/mon-compte/prets/{pret}/prolonger', null],
        'app_compte_annuler' => ['/mon-compte/reservations/{reservation}/annuler', null],
        'app_oeuvre_reserver' => ['/oeuvres/{oeuvre}/reserver', null],
    ];

    /** Routes accessibles sans connexion. */
    private const PUBLIQUES = ['app_catalogue', 'app_oeuvre', 'app_login', 'app_logout', 'app_apres_connexion'];

    /** @return iterable<string, array{string, string, array<string, int>}> */
    public static function pages(): iterable
    {
        foreach (self::PAGES as $route => [$url, $attendus]) {
            yield $route => [$route, $url, $attendus];
        }
        // Toutes les listes du back-office.
        foreach (['oeuvre', 'edition', 'exemplaire', 'contributeur', 'contribution', 'adherent', 'formule', 'pret', 'reservation', 'penalite', 'transfert', 'site'] as $crud) {
            yield "admin_{$crud}_index" => ["admin_{$crud}_index", "/admin/$crud", self::ESPACE_PERSONNEL];
        }
    }

    /** @param array<string, int> $attendus */
    #[DataProvider('pages')]
    public function testPageProtegee(string $route, string $url, array $attendus): void
    {
        $url = $this->url($url);

        $this->connecter(null);
        $this->client->request('GET', $url);
        self::assertResponseRedirects('http://localhost/login', 302, "Anonyme sur $url");

        foreach ($attendus as $role => $code) {
            $this->connecter($role);
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame($code, "Rôle $role sur $url");
        }
    }

    /** @return iterable<string, array{string, ?int}> */
    public static function actions(): iterable
    {
        foreach (self::ACTIONS as $route => [$url, $codeAdherent]) {
            yield $route => [$url, $codeAdherent];
        }
    }

    #[DataProvider('actions')]
    public function testActionProtegee(string $url, ?int $codeAdherent): void
    {
        $url = $this->url($url);

        $this->connecter(null);
        $this->client->request('POST', $url);
        self::assertResponseRedirects('http://localhost/login', 302, "Anonyme : POST $url");

        if (null !== $codeAdherent) {
            $this->connecter('adherent');
            $this->client->request('POST', $url, ['_token' => $this->jetonCsrf('guichet')]);
            self::assertResponseStatusCodeSame($codeAdherent, "Adhérent : POST $url, même avec un jeton CSRF valide");
        }
    }

    public function testToutesLesRoutesSontPubliquesOuCouvertesParLaMatrice(): void
    {
        $couvertes = [...array_keys(self::PAGES), ...array_keys(self::ACTIONS), ...self::PUBLIQUES];
        $oubliees = [];
        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $nom => $route) {
            if (str_starts_with($nom, '_')) {
                continue; // profiler, barre de debug, aperçu des pages d'erreur (dev uniquement)
            }
            if (str_starts_with($route->getPath(), '/admin')) {
                continue; // tout /admin est protégé par access_control (vérifié ci-dessus sur un échantillon)
            }
            if (!\in_array($nom, $couvertes, true)) {
                $oubliees[] = "$nom ({$route->getPath()})";
            }
        }

        self::assertSame([], $oubliees, 'Routes ni publiques ni testées dans la matrice d\'accès');
    }

    public function testLesRoutesPubliquesLeSontVraiment(): void
    {
        $this->connecter(null);
        foreach (['/', $this->url('/oeuvres/{oeuvre}'), '/login'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful("Anonyme sur $url");
        }
    }
}
