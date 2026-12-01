<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Exemplaire;
use App\Entity\Oeuvre;
use App\Entity\Site;
use App\Enum\StatutExemplaire;
use Doctrine\DBAL\LockMode;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Exemplaire>
 */
class ExemplaireRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Exemplaire::class);
    }

    /** @return array<string, int> nombre d'exemplaires par valeur de statut */
    public function compterParStatut(): array
    {
        $lignes = $this->createQueryBuilder('e')
            ->select('e.statut AS statut, COUNT(e.id) AS nombre')
            ->groupBy('e.statut')
            ->getQuery()
            ->getArrayResult();

        $resultat = [];
        foreach ($lignes as $ligne) {
            $resultat[$ligne['statut']->value] = (int) $ligne['nombre'];
        }

        return $resultat;
    }

    /**
     * Exemplaires DISPONIBLE d'une œuvre, ceux du site donné en premier, verrouillés (FOR UPDATE).
     * À appeler dans une transaction.
     *
     * @return list<Exemplaire>
     */
    public function disponiblesPourOeuvre(Oeuvre $oeuvre, Site $sitePrefere): array
    {
        return $this->createQueryBuilder('x')
            ->addSelect('CASE WHEN x.siteActuel = :site THEN 0 ELSE 1 END AS HIDDEN priorite')
            ->join('x.edition', 'e')
            ->where('e.oeuvre = :oeuvre')
            ->andWhere('x.statut = :disponible')
            ->setParameter('oeuvre', $oeuvre)
            ->setParameter('site', $sitePrefere)
            ->setParameter('disponible', StatutExemplaire::DISPONIBLE)
            ->orderBy('priorite', 'ASC')
            ->addOrderBy('x.id', 'ASC')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();
    }

    /**
     * Exemplaires disponibles en rayon, par œuvre puis par site actuel.
     *
     * @param list<Oeuvre> $oeuvres
     *
     * @return array<int, array<string, int>> id d'œuvre => [nom du site => nombre disponible]
     */
    public function disponiblesParSitePour(array $oeuvres): array
    {
        if ([] === $oeuvres) {
            return [];
        }
        $lignes = $this->createQueryBuilder('x')
            ->select('IDENTITY(e.oeuvre) AS oeuvre, s.nom AS site, COUNT(x.id) AS nombre')
            ->join('x.edition', 'e')
            ->join('x.siteActuel', 's')
            ->where('e.oeuvre IN (:oeuvres)')
            ->andWhere('x.statut = :disponible')
            ->setParameter('oeuvres', $oeuvres)
            ->setParameter('disponible', StatutExemplaire::DISPONIBLE)
            ->groupBy('e.oeuvre, s.id')
            ->orderBy('s.nom')
            ->getQuery()
            ->getArrayResult();

        $resultat = [];
        foreach ($lignes as $ligne) {
            $resultat[(int) $ligne['oeuvre']][$ligne['site']] = (int) $ligne['nombre'];
        }

        return $resultat;
    }

    /**
     * Exemplaires d'une œuvre encore au fonds (ni perdus ni retirés), avec édition et sites.
     *
     * @return list<Exemplaire>
     */
    public function auFondsPourOeuvre(Oeuvre $oeuvre): array
    {
        return $this->createQueryBuilder('x')
            ->addSelect('e', 'sa', 'sr')
            ->join('x.edition', 'e')
            ->join('x.siteActuel', 'sa')
            ->join('x.siteRattachement', 'sr')
            ->where('e.oeuvre = :oeuvre')
            ->andWhere('x.statut NOT IN (:horsFonds)')
            ->setParameter('oeuvre', $oeuvre)
            ->setParameter('horsFonds', [StatutExemplaire::PERDU, StatutExemplaire::RETIRE])
            ->orderBy('e.annee', 'DESC')
            ->addOrderBy('x.codeBarre', 'ASC')
            ->getQuery()
            ->getResult();
    }

    // ——— Statistiques : fonds actuel (exemplaires ni perdus ni retirés) ———

    /** @return array<string, int> valeur de TypeOeuvre => nombre d'exemplaires */
    public function fondsParType(): array
    {
        $lignes = $this->auFonds()
            ->select('o.type AS cle, COUNT(x.id) AS nombre')
            ->join('x.edition', 'e')
            ->join('e.oeuvre', 'o')
            ->groupBy('o.type')
            ->getQuery()
            ->getArrayResult();

        return array_column(array_map(static fn (array $l) => ['cle' => $l['cle']->value, 'nombre' => (int) $l['nombre']], $lignes), 'nombre', 'cle');
    }

    /** @return array<string, int> nom du site de rattachement => nombre d'exemplaires */
    public function fondsParSite(): array
    {
        $lignes = $this->auFonds()
            ->select('s.nom AS cle, COUNT(x.id) AS nombre')
            ->join('x.siteRattachement', 's')
            ->groupBy('s.id')
            ->orderBy('s.nom')
            ->getQuery()
            ->getArrayResult();

        return array_map('intval', array_column($lignes, 'nombre', 'cle'));
    }

    private function auFonds(): QueryBuilder
    {
        return $this->createQueryBuilder('x')
            ->where('x.statut NOT IN (:horsFonds)')
            ->setParameter('horsFonds', [StatutExemplaire::PERDU, StatutExemplaire::RETIRE]);
    }
}
