<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Penalite;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Penalite>
 */
class PenaliteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Penalite::class);
    }

    /** Total des pénalités non payées, en chaîne décimale (ex. « 133.00 »). */
    public function totalImpaye(): string
    {
        return (string) ($this->createQueryBuilder('p')
            ->select('SUM(p.montant)')
            ->where('p.payee = false')
            ->getQuery()
            ->getSingleScalarResult() ?? '0.00');
    }
}
