<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Reservation;
use App\Entity\Adherent;
use App\Entity\Exemplaire;
use App\Entity\Oeuvre;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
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

    /** Réservation A_RETIRER pour laquelle cet exemplaire est mis de côté. */
    public function trouverARetirerPour(Exemplaire $exemplaire): ?Reservation
    {
        return $this->findOneBy(['exemplaire' => $exemplaire, 'statut' => StatutReservation::A_RETIRER]);
    }

    /** Réservation de l'adhérent encore dans la file (EN_ATTENTE, sans exemplaire) pour cette œuvre. */
    public function trouverEnFilePour(Adherent $adherent, Oeuvre $oeuvre): ?Reservation
    {
        return $this->findOneBy(['adherent' => $adherent, 'oeuvre' => $oeuvre, 'statut' => StatutReservation::EN_ATTENTE, 'exemplaire' => null]);
    }

    /**
     * Premier réservant de la file d'une œuvre (EN_ATTENTE sans exemplaire, ordre d'arrivée).
     * La ligne est verrouillée (FOR UPDATE) : deux retours simultanés ne servent pas le même réservant.
     * À appeler dans une transaction.
     */
    public function premiereEnFile(Oeuvre $oeuvre): ?Reservation
    {
        return $this->createQueryBuilder('r')
            ->where('r.oeuvre = :oeuvre')
            ->andWhere('r.statut = :statut')
            ->andWhere('r.exemplaire IS NULL')
            ->setParameter('oeuvre', $oeuvre)
            ->setParameter('statut', StatutReservation::EN_ATTENTE)
            ->orderBy('r.creeeLe', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    /** Nombre d'adhérents qui attendent l'œuvre (EN_ATTENTE sans exemplaire attribué). */
    public function compterEnFilePour(Oeuvre $oeuvre): int
    {
        return $this->count(['oeuvre' => $oeuvre, 'statut' => StatutReservation::EN_ATTENTE, 'exemplaire' => null]);
    }

    /** Réservations qui comptent dans le quota de la formule : EN_ATTENTE et A_RETIRER. */
    public function compterActivesPour(Adherent $adherent): int
    {
        return $this->count(['adherent' => $adherent, 'statut' => [StatutReservation::EN_ATTENTE, StatutReservation::A_RETIRER]]);
    }

    public function aUneReservationActive(Adherent $adherent, Oeuvre $oeuvre): bool
    {
        return $this->count(['adherent' => $adherent, 'oeuvre' => $oeuvre, 'statut' => [StatutReservation::EN_ATTENTE, StatutReservation::A_RETIRER]]) > 0;
    }

    /**
     * Réservations A_RETIRER dont le délai est dépassé : la limite (dernier jour inclus) est avant aujourd'hui.
     *
     * @return list<Reservation>
     */
    public function trouverARetirerExpirees(\DateTimeImmutable $aujourdhui): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.statut = :statut')
            ->andWhere('r.limiteRetrait < :aujourdhui')
            ->setParameter('statut', StatutReservation::A_RETIRER)
            ->setParameter('aujourdhui', $aujourdhui->setTime(0, 0), Types::DATE_IMMUTABLE)
            ->orderBy('r.limiteRetrait', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** Réservation EN_ATTENTE à laquelle cet exemplaire (en transit) est déjà attribué. */
    public function trouverEnAttenteAttribueeA(Exemplaire $exemplaire): ?Reservation
    {
        return $this->findOneBy(['exemplaire' => $exemplaire, 'statut' => StatutReservation::EN_ATTENTE]);
    }

    /** @return list<Reservation> réservations EN_ATTENTE et A_RETIRER d'un adhérent, les plus anciennes d'abord */
    public function activesPour(Adherent $adherent): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('o', 's')
            ->join('r.oeuvre', 'o')
            ->join('r.siteRetrait', 's')
            ->where('r.adherent = :adherent')
            ->andWhere('r.statut IN (:actives)')
            ->setParameter('adherent', $adherent)
            ->setParameter('actives', [StatutReservation::EN_ATTENTE, StatutReservation::A_RETIRER])
            ->orderBy('r.creeeLe', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
