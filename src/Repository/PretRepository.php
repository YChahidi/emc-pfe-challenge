<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Pret;
use App\Entity\Adherent;
use App\Entity\Exemplaire;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Pret>
 */
class PretRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Pret::class);
    }

    public function compterEnCours(): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.retour IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Prêts en cours dont l'échéance (dernier jour inclus) est passée à la date donnée. */
    public function compterEnRetard(\DateTimeImmutable $le): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.retour IS NULL')
            ->andWhere('p.echeance < :jour')
            ->setParameter('jour', $le->setTime(0, 0), Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function compterEnCoursPour(Adherent $adherent): int
    {
        return $this->count(['adherent' => $adherent, 'retour' => null]);
    }

    public function trouverEnCoursPour(Exemplaire $exemplaire): ?Pret
    {
        return $this->findOneBy(['exemplaire' => $exemplaire, 'retour' => null]);
    }
}
