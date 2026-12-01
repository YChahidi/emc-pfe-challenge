<?php

declare(strict_types=1);

namespace App\Tests\Concurrence;

use App\Entity\Pret;
use App\Enum\StatutExemplaire;
use App\Exception\RegleMetierException;
use App\Service\PretService;
use App\Tests\Service\ServiceTestCase;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\Process\Process;

/**
 * Deux emprunts simultanés du même exemplaire ne doivent pas réussir tous les deux.
 *
 * PHP n'a pas de threads et l'extension pcntl (fork) n'est pas disponible ici : la concurrence
 * est reproduite avec plusieurs connexions MySQL réelles, sur la vraie base de test.
 *
 * Hors transaction DAMA (#[SkipDatabaseRollback]) : les autres connexions doivent voir les données,
 * qui sont donc réellement validées en base puis effacées après chaque test.
 */
#[SkipDatabaseRollback]
final class ConcurrenceEmpruntTest extends ServiceTestCase
{
    protected function tearDown(): void
    {
        (new ORMPurger($this->em()))->purge();
        parent::tearDown();
    }

    /**
     * Test déterministe : une seconde connexion (« un autre poste ») tient le verrou de l'exemplaire,
     * comme un emprunt en cours. Le service doit attendre ce verrou au lieu de lire la ligne :
     * sans SELECT … FOR UPDATE, il lirait l'ancien état (DISPONIBLE) et prêterait l'exemplaire une seconde fois.
     */
    public function testUnEmpruntAttendLeVerrouDUnEmpruntEnCoursSurUnAutrePoste(): void
    {
        $exemplaire = $this->exemplaire();
        $adherent = $this->adherent();
        $autrePoste = $this->nouvelleConnexion();

        $autrePoste->beginTransaction();
        $autrePoste->fetchOne('SELECT statut FROM exemplaire WHERE id = ? FOR UPDATE', [$exemplaire->getId()]);
        $this->em()->getConnection()->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            self::service(PretService::class)->emprunter($adherent, $exemplaire);
            self::fail('L\'emprunt aurait dû attendre le verrou de l\'autre poste');
        } catch (RegleMetierException $e) {
            self::assertSame(RegleMetierException::operationConcurrente($exemplaire)->getMessage(), $e->getMessage());
        }

        // L'autre poste termine son emprunt…
        $autrePoste->executeStatement("UPDATE exemplaire SET statut = 'EMPRUNTE' WHERE id = ?", [$exemplaire->getId()]);
        $autrePoste->commit();

        // … et une nouvelle tentative décide sur l'état réel relu en base, pas sur l'entité en mémoire.
        self::assertSame(StatutExemplaire::DISPONIBLE, $exemplaire->getStatut(), 'État périmé en mémoire');
        try {
            self::service(PretService::class)->emprunter($adherent, $exemplaire);
            self::fail('L\'exemplaire est déjà emprunté par l\'autre poste');
        } catch (RegleMetierException $e) {
            self::assertSame("L'exemplaire {$exemplaire->getCodeBarre()} n'est pas disponible (statut : emprunté).", $e->getMessage());
        } finally {
            $autrePoste->close();
        }
        self::assertSame(0, $this->em()->getRepository(Pret::class)->count([]), 'Aucun prêt créé par ce poste');
    }

    /**
     * Test réellement parallèle : deux processus PHP indépendants (chacun son noyau Symfony et sa
     * connexion MySQL) tentent d'emprunter le même exemplaire au même instant, sur plusieurs manches.
     */
    public function testDeuxProcessusSimultanesNObtiennentQuUnSeulPret(): void
    {
        foreach (range(1, 3) as $manche) {
            $exemplaire = $this->exemplaire($this->oeuvre("Manche $manche"));
            $adherents = [$this->adherent(['finAbonnement' => new \DateTimeImmutable('2099-12-31')]), $this->adherent(['finAbonnement' => new \DateTimeImmutable('2099-12-31')])];
            $depart = (int) (microtime(true) * 1_000_000) + 2_500_000; // laisse le temps aux deux noyaux de démarrer

            $processus = array_map(static fn ($adherent) => new Process(
                [\PHP_BINARY, 'tests/Concurrence/emprunter.php', (string) $adherent->getId(), (string) $exemplaire->getId(), (string) $depart],
                \dirname(__DIR__, 2),
            ), $adherents);
            array_walk($processus, static fn (Process $p) => $p->start());
            $resultats = array_map(static function (Process $p): array {
                $p->wait();
                self::assertTrue($p->isSuccessful(), $p->getErrorOutput());

                return json_decode(trim($p->getOutput()), true, flags: \JSON_THROW_ON_ERROR);
            }, $processus);

            $reussis = array_filter($resultats, static fn (array $r) => $r['ok']);
            self::assertCount(1, $reussis, "Manche $manche : un seul emprunt doit réussir — ".json_encode($resultats, \JSON_UNESCAPED_UNICODE));
            $refus = array_values(array_filter($resultats, static fn (array $r) => !$r['ok']))[0];
            self::assertStringContainsString("L'exemplaire {$exemplaire->getCodeBarre()} n'est pas disponible (statut : emprunté)", $refus['message']);

            $this->em()->clear();
            self::assertSame(1, $this->em()->getRepository(Pret::class)->count(['exemplaire' => $exemplaire->getId()]), "Manche $manche : un seul prêt en base");
        }
    }

    private function nouvelleConnexion(): Connection
    {
        $parametres = $this->em()->getConnection()->getParams();

        return DriverManager::getConnection($parametres);
    }
}
