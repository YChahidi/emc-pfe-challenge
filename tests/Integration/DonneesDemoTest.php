<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Story\AppStory;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Charge les données de démonstration dans la base de test et vérifie volumes et invariants.
 * Une seule méthode : le chargement prend quelques secondes et la base est réinitialisée entre deux tests.
 */
final class DonneesDemoTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private Connection $db;

    protected function tearDown(): void
    {
        AppStory::$seed = AppStory::SEED_PAR_DEFAUT;
        parent::tearDown();
    }

    /**
     * Le seed par défaut, et d'autres seeds : les invariants ne doivent pas dépendre du hasard.
     * Régression : avec le seed 5, les scénarios de perte et de dégradation prêtaient à des
     * adhérents dont l'abonnement avait déjà expiré.
     *
     * @return iterable<string, array{int}>
     */
    public static function seeds(): iterable
    {
        yield 'seed par défaut' => [AppStory::SEED_PAR_DEFAUT];
        yield 'seed 5 (régression : prêt après expiration)' => [5];
    }

    #[DataProvider('seeds')]
    public function testLesDonneesDeDemoOntLesVolumesAttendusEtRespectentLesInvariants(int $seed): void
    {
        AppStory::$seed = $seed;
        AppStory::load();
        $this->db = self::getContainer()->get(Connection::class);

        $this->verifierVolumes();
        $this->verifierAucunPretQuiSeChevauche();
        $this->verifierStatutEmprunteEgalPretEnCours();
        $this->verifierQuotasEtAbonnements();
        $this->verifierComptesDeDemo();
    }

    private function verifierVolumes(): void
    {
        self::assertSame(2, $this->compter('SELECT COUNT(*) FROM site'));
        self::assertSame(3, $this->compter('SELECT COUNT(*) FROM formule'));
        self::assertSame(300, $this->compter('SELECT COUNT(*) FROM oeuvre'));
        self::assertSame(400, $this->compter('SELECT COUNT(*) FROM edition'));
        self::assertSame(600, $this->compter('SELECT COUNT(*) FROM exemplaire'));
        self::assertSame(150, $this->compter('SELECT COUNT(*) FROM adherent'));
        self::assertSame(3, $this->compter("SELECT COUNT(DISTINCT type) FROM oeuvre"), 'Livres, BD et DVD attendus');
        self::assertSame(2, $this->compter('SELECT COUNT(DISTINCT site_rattachement_id) FROM exemplaire'), 'Exemplaires répartis sur les deux sites');

        self::assertGreaterThanOrEqual(80, $this->compter('SELECT COUNT(*) FROM pret WHERE retour IS NULL'), 'Prêts en cours');
        self::assertGreaterThan(0, $this->compter('SELECT COUNT(*) FROM pret WHERE retour IS NULL AND echeance < CURDATE()'), 'Prêts en retard');
        self::assertGreaterThan(500, $this->compter('SELECT COUNT(*) FROM pret WHERE retour IS NOT NULL'), 'Historique de prêts');
        self::assertGreaterThan(0, $this->compter("SELECT COUNT(*) FROM reservation WHERE statut = 'EN_ATTENTE'"), 'Réservations en file');
        self::assertGreaterThan(0, $this->compter('SELECT COUNT(*) FROM penalite'), 'Pénalités');
    }

    private function verifierAucunPretQuiSeChevauche(): void
    {
        self::assertSame(0, $this->compter(<<<'SQL'
            SELECT COUNT(*) FROM pret a
            JOIN pret b ON a.exemplaire_id = b.exemplaire_id AND a.id < b.id
            WHERE a.debut < COALESCE(b.retour, '9999-12-31') AND b.debut < COALESCE(a.retour, '9999-12-31')
            SQL), 'Deux prêts se chevauchent sur un même exemplaire');
    }

    private function verifierStatutEmprunteEgalPretEnCours(): void
    {
        self::assertSame(0, $this->compter(<<<'SQL'
            SELECT COUNT(*) FROM exemplaire x
            WHERE x.statut = 'EMPRUNTE'
              AND NOT EXISTS (SELECT 1 FROM pret p WHERE p.exemplaire_id = x.id AND p.retour IS NULL)
            SQL), 'Exemplaire EMPRUNTE sans prêt en cours');
        self::assertSame(0, $this->compter(<<<'SQL'
            SELECT COUNT(*) FROM pret p JOIN exemplaire x ON x.id = p.exemplaire_id
            WHERE p.retour IS NULL AND x.statut <> 'EMPRUNTE'
            SQL), 'Prêt en cours sur un exemplaire non EMPRUNTE');
    }

    private function verifierQuotasEtAbonnements(): void
    {
        self::assertSame(0, $this->compter(<<<'SQL'
            SELECT COUNT(*) FROM (
                SELECT a.id FROM pret p
                JOIN adherent a ON a.id = p.adherent_id
                JOIN formule f ON f.id = a.formule_id
                WHERE p.retour IS NULL
                GROUP BY a.id, f.max_prets
                HAVING COUNT(*) > f.max_prets
            ) depassements
            SQL), 'Quota de prêts de la formule dépassé');
        self::assertSame(0, $this->compter(<<<'SQL'
            SELECT COUNT(*) FROM pret p JOIN adherent a ON a.id = p.adherent_id
            WHERE DATE(p.debut) > a.fin_abonnement
            SQL), 'Prêt consenti après la fin de l\'abonnement');
    }

    private function verifierComptesDeDemo(): void
    {
        $comptes = $this->db->fetchAllKeyValue('SELECT email, roles FROM user ORDER BY email');
        self::assertSame(['adherent@demo.ma', 'admin@demo.ma', 'biblio@demo.ma'], array_keys($comptes));
        self::assertSame(['ROLE_ADMIN'], json_decode((string) $comptes['admin@demo.ma'], true));
        self::assertSame(['ROLE_BIBLIOTHECAIRE'], json_decode((string) $comptes['biblio@demo.ma'], true));
        self::assertSame('AGA-00001', $this->db->fetchOne(
            "SELECT a.numero_carte FROM adherent a JOIN user u ON u.id = a.user_id WHERE u.email = 'adherent@demo.ma'",
        ));
        self::assertGreaterThan(20.0, (float) $this->db->fetchOne(
            "SELECT SUM(p.montant) FROM penalite p JOIN adherent a ON a.id = p.adherent_id WHERE a.numero_carte = 'AGA-00002' AND p.payee = 0",
        ), 'L\'adhérent AGA-00002 doit être bloqué (> 20 MAD impayés)');
    }

    private function compter(string $sql): int
    {
        return (int) $this->db->fetchOne($sql);
    }
}
