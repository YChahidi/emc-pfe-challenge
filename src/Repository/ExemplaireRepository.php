<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Exemplaire;
use App\Entity\Oeuvre;
use App\Entity\Site;
use App\Enum\StatutExemplaire;
use Doctrine\DBAL\LockMode;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
}
