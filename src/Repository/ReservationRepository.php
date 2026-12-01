<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Reservation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use App\Enum\StatutReservation;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    public function compterParStatut(StatutReservation $statut): int
    {
        return $this->count(['statut' => $statut]);
    }

    /** Réservations EN_ATTENTE encore dans la file (aucun exemplaire attribué). */
    public function compterEnFile(): int
    {
        return $this->count(['statut' => StatutReservation::EN_ATTENTE, 'exemplaire' => null]);
    }

    /** Réservations EN_ATTENTE dont l'exemplaire attribué est en route vers le site de retrait. */
    public function compterEnTransit(): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.statut = :statut')
            ->andWhere('r.exemplaire IS NOT NULL')
            ->setParameter('statut', StatutReservation::EN_ATTENTE)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
