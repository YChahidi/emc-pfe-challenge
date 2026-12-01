<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Exemplaire;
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
}
