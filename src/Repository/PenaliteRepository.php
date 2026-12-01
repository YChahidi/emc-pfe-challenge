<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Penalite;
use App\Entity\Pret;
use App\Enum\TypePenalite;
use App\Entity\Adherent;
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

    /** Total des pénalités non payées d'un adhérent (« 0.00 » s'il n'y en a pas). */
    public function totalImpayePour(Adherent $adherent): string
    {
        return (string) ($this->createQueryBuilder('p')
            ->select('SUM(p.montant)')
            ->where('p.adherent = :adherent')
            ->andWhere('p.payee = false')
            ->setParameter('adherent', $adherent)
            ->getQuery()
            ->getSingleScalarResult() ?? '0.00');
    }

    public function retardPour(Pret $pret): ?Penalite
    {
        return $this->findOneBy(['pret' => $pret, 'type' => TypePenalite::RETARD]);
    }

    /** @return list<Penalite> pénalités d'un adhérent, les plus récentes d'abord */
    public function pour(Adherent $adherent): array
    {
        return $this->findBy(['adherent' => $adherent], ['creeeLe' => 'DESC']);
    }
}
