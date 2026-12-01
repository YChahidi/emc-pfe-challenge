<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Story\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Test de fumée du back-office avec les données de démonstration : pour chaque CRUD, les pages
 * liste, détail, modification et création (quand l'interface les propose) répondent 200 et ne
 * contiennent ni « Inaccessible » (propriété illisible par EasyAdmin) ni message d'erreur.
 *
 * Une propriété illisible ne s'affiche pas toujours « Inaccessible » : selon le contexte, EasyAdmin
 * la montre vide (« Aucun(e) »). D'où deux contrôles de plus : une colonne booléenne affiche
 * « Oui » ou « Non », et une colonne d'index n'est jamais vide sur toutes les lignes.
 *
 * Les liens sont ceux réellement affichés sur la liste : une action désactivée n'est pas visitée.
 * Une seule méthode, pour ne charger les données de démo qu'une fois (environ 5 s).
 */
final class BackOfficeFumeeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const CRUDS = ['oeuvre', 'edition', 'exemplaire', 'contributeur', 'contribution', 'adherent', 'formule', 'site', 'pret', 'reservation', 'penalite', 'transfert'];
    private const MOTS_INTERDITS = ['inaccessible', 'exception', 'erreur', 'error'];

    private KernelBrowser $client;

    public function testToutesLesPagesDuBackOfficeSAffichentSansErreurAvecLesDonneesDeDemo(): void
    {
        $this->client = self::createClient();
        AppStory::load();
        $biblio = self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'biblio@demo.ma']);
        $this->client->loginUser($biblio);

        $problemes = $this->verifier('/admin');
        $visitees = 1;
        foreach (self::CRUDS as $crud) {
            $liste = "/admin/$crud";
            $problemes = [...$problemes, ...$this->verifier($liste)];
            $crawler = $this->client->getCrawler();
            ++$visitees;

            $liens = array_filter([
                'détail' => $crawler->filter('table.datagrid tbody tr a.action-detail')->first(),
                'modification' => $crawler->filter('table.datagrid tbody tr a.action-edit')->first(),
                'création' => $crawler->filter('a.action-new')->first(),
            ], static fn ($lien) => $lien->count() > 0);

            if (!isset($liens['détail'])) {
                $problemes[] = "$liste : aucun lien vers une page de détail";
            }
            foreach ($liens as $page => $lien) {
                $url = parse_url((string) $lien->attr('href'), \PHP_URL_PATH);
                $problemes = [...$problemes, ...array_map(static fn ($p) => "[$crud/$page] $p", $this->verifier($url))];
                ++$visitees;
            }
        }

        self::assertSame([], $problemes, "Pages en erreur :\n".implode("\n", $problemes));
        self::assertGreaterThanOrEqual(40, $visitees, 'Toutes les pages attendues ont été visitées');
    }

    /** @return list<string> problèmes trouvés sur la page */
    private function verifier(string $url): array
    {
        $crawler = $this->client->request('GET', $url);
        $statut = $this->client->getResponse()->getStatusCode();
        if (200 !== $statut) {
            return ["$url : code $statut"];
        }

        $zone = $crawler->filter('article.content');
        $contenu = mb_strtolower(($zone->count() > 0 ? $zone : $crawler->filter('body'))->text());
        $problemes = [];
        foreach (self::MOTS_INTERDITS as $mot) {
            if (str_contains($contenu, $mot)) {
                $extrait = mb_substr($contenu, max(0, mb_strpos($contenu, $mot) - 40), 100);
                $problemes[] = "$url : « $mot » dans la page (…{$extrait}…)";
            }
        }

        // Liste : chaque cellule booléenne vaut Oui ou Non ; aucune colonne n'est vide sur toutes les lignes.
        foreach ($crawler->filter('table.datagrid tbody td.field-boolean') as $cellule) {
            $texte = trim($cellule->textContent);
            if (!\in_array($texte, ['Oui', 'Non'], true)) {
                $problemes[] = "$url : colonne booléenne « {$cellule->getAttribute('data-column')} » = « $texte »";
                break;
            }
        }
        $colonnes = [];
        foreach ($crawler->filter('table.datagrid tbody td[data-column]') as $cellule) {
            $colonnes[$cellule->getAttribute('data-column')][] = trim($cellule->textContent);
        }
        foreach ($colonnes as $colonne => $valeurs) {
            if (\count($valeurs) > 1 && [] === array_diff($valeurs, ['Aucun(e)', ''])) {
                $problemes[] = "$url : colonne « $colonne » vide sur toutes les lignes";
            }
        }

        return $problemes;
    }
}
