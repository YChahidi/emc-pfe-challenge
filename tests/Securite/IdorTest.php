<?php

declare(strict_types=1);

namespace App\Tests\Securite;

use App\Entity\Pret;
use App\Entity\Reservation;
use App\Enum\StatutReservation;

/**
 * IDOR : un adhérent connecté modifie l'identifiant dans l'URL pour viser le prêt ou la
 * réservation d'un autre. Il obtient 404 (l'existence du dossier n'est pas révélée) et rien
 * ne change, même avec un jeton CSRF valide : c'est bien le contrôle de propriété qui bloque.
 */
final class IdorTest extends SecuriteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->connecter('adherent');
    }

    public function testTemoinLeJetonForgeFonctionneSurSonPropreDossier(): void
    {
        $url = $this->url('/mon-compte/prets/{pret}/prolonger');
        $this->client->request('POST', $url, ['_token' => $this->jetonCsrf('prolonger-'.$this->ids['{pret}'])]);

        self::assertResponseRedirects('/mon-compte', 303);
        self::assertSame(1, $this->relirePret($this->ids['{pret}'])->getNbProlongations(), 'Sans ce témoin, un 404 pourrait venir d\'un jeton mal forgé');
    }

    public function testVoirLePretDUnAutre(): void
    {
        $this->client->request('GET', "/mon-compte/prets/{$this->pretAutre->getId()}");

        self::assertResponseStatusCodeSame(404);
    }

    public function testProlongerLePretDUnAutre(): void
    {
        $id = $this->pretAutre->getId();
        $echeance = $this->pretAutre->getEcheance()->format('Y-m-d');

        $this->client->request('POST', "/mon-compte/prets/$id/prolonger", ['_token' => $this->jetonCsrf("prolonger-$id")]);

        self::assertResponseStatusCodeSame(404);
        $pret = $this->relirePret($id);
        self::assertSame(0, $pret->getNbProlongations());
        self::assertSame($echeance, $pret->getEcheance()->format('Y-m-d'));
    }

    public function testVoirLaReservationDUnAutre(): void
    {
        $this->client->request('GET', "/mon-compte/reservations/{$this->reservationAutre->getId()}");

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnnulerLaReservationDUnAutre(): void
    {
        $id = $this->reservationAutre->getId();

        $this->client->request('POST', "/mon-compte/reservations/$id/annuler", ['_token' => $this->jetonCsrf("annuler-$id")]);

        self::assertResponseStatusCodeSame(404);
        $this->em()->clear();
        self::assertSame(StatutReservation::EN_ATTENTE, $this->em()->find(Reservation::class, $id)->getStatut());
    }

    public function testLeDossierDUnAutreNApparaitPasDansMonEspace(): void
    {
        $this->client->request('GET', '/mon-compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists(\sprintf('a[href="/mon-compte/prets/%d"]', $this->pretAutre->getId()));
        self::assertSelectorNotExists(\sprintf('a[href="/mon-compte/reservations/%d"]', $this->reservationAutre->getId()));
        self::assertSelectorExists(\sprintf('a[href="/mon-compte/prets/%d"]', $this->ids['{pret}']));
    }

    private function relirePret(int $id): Pret
    {
        $this->em()->clear();

        return $this->em()->find(Pret::class, $id);
    }
}
