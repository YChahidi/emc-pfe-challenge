<?php

declare(strict_types=1);

namespace App\Tests\Securite;

use App\Entity\Pret;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfert;
use App\Enum\StatutReservation;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\RouterInterface;

/**
 * Toute action POST exige un jeton CSRF : sans jeton (ou avec un faux), la requête d'un
 * utilisateur pourtant autorisé est refusée et ne produit aucun effet.
 * Symfony traite un jeton invalide comme une erreur d'authentification : redirection vers /login.
 */
final class CsrfTest extends SecuriteTestCase
{
    /** Action POST => [URL, rôle autorisé, paramètres valides hors jeton]. */
    private const ACTIONS = [
        'app_guichet_site' => ['/guichet/site', 'bibliothecaire', ['site' => '{site}']],
        'app_guichet_emprunter' => ['/guichet/emprunter', 'bibliothecaire', ['carte' => 'X', 'code' => 'Y']],
        'app_guichet_rendre' => ['/guichet/rendre', 'bibliothecaire', ['code' => 'Y']],
        'app_guichet_prolonger' => ['/guichet/prolonger', 'bibliothecaire', ['code' => 'Y']],
        'app_guichet_perte' => ['/guichet/perte', 'bibliothecaire', ['code' => 'Y']],
        'app_guichet_degradation' => ['/guichet/degradation', 'bibliothecaire', ['code' => 'Y', 'montant' => '10']],
        'app_guichet_receptionner' => ['/guichet/transferts/{transfert}/receptionner', 'bibliothecaire', []],
        'app_compte_prolonger' => ['/mon-compte/prets/{pret}/prolonger', 'adherent', []],
        'app_compte_annuler' => ['/mon-compte/reservations/{reservation}/annuler', 'adherent', []],
        'app_oeuvre_reserver' => ['/oeuvres/{oeuvre}/reserver', 'adherent', ['site' => '{site}']],
    ];

    /** @return iterable<string, array{string, string, array<string, string>, ?string}> */
    public static function actions(): iterable
    {
        foreach (self::ACTIONS as $route => [$url, $role, $parametres]) {
            yield "$route sans jeton" => [$url, $role, $parametres, null];
            yield "$route avec un faux jeton" => [$url, $role, $parametres, 'faux-jeton'];
        }
    }

    /** @param array<string, string> $parametres */
    #[DataProvider('actions')]
    public function testUneActionPostSansJetonValideEstRefuseeSansEffet(string $url, string $role, array $parametres, ?string $jeton): void
    {
        $this->connecter($role);
        $avant = $this->etat();

        $this->client->request('POST', $this->url($url), array_map(fn ($v) => $this->url($v), $parametres) + (null === $jeton ? [] : ['_token' => $jeton]));

        self::assertResponseRedirects('http://localhost/login', 302);
        self::assertSame($avant, $this->etat(), 'Aucun effet en base');
    }

    public function testToutesLesActionsPostDeLApplicationSontTestees(): void
    {
        $nonTestees = [];
        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $nom => $route) {
            $methodes = $route->getMethods();
            if (\in_array('POST', $methodes, true) && !str_starts_with($route->getPath(), '/admin') && !isset(self::ACTIONS[$nom]) && 'app_login' !== $nom) {
                $nonTestees[] = $nom;
            }
        }

        self::assertSame([], $nonTestees, 'Actions POST sans test CSRF');
    }

    public function testLaConnexionExigeUnJeton(): void
    {
        $this->connecter(null);

        $this->client->request('POST', '/login', ['_username' => 'biblio@test.ma', '_password' => 'password']);

        self::assertResponseRedirects('http://localhost/login');
        $this->client->followRedirect();
        self::assertSelectorExists('.alert-danger');
        self::assertNull(self::getContainer()->get('security.token_storage')->getToken());
    }

    public function testLeBackOfficeRefuseUnFormulaireSansJeton(): void
    {
        $this->connecter('bibliothecaire');
        $sites = $this->em()->getRepository(Site::class)->count([]);

        $this->client->request('POST', '/admin/site/new', ['Site' => ['nom' => 'Site pirate', 'adresse' => 'Nulle part']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($sites, $this->em()->getRepository(Site::class)->count([]));
    }

    /** Empreinte de ce que les actions pourraient modifier. */
    private function etat(): array
    {
        $this->em()->clear();

        return [
            'prets' => $this->em()->getRepository(Pret::class)->count([]),
            'prolongations' => array_sum(array_map(static fn (Pret $p) => $p->getNbProlongations(), $this->em()->getRepository(Pret::class)->findAll())),
            'reservations' => $this->em()->getRepository(Reservation::class)->count(['statut' => StatutReservation::EN_ATTENTE]),
            'transferts_recus' => \count(array_filter($this->em()->getRepository(Transfert::class)->findAll(), static fn (Transfert $t) => !$t->estEnCours())),
        ];
    }
}
