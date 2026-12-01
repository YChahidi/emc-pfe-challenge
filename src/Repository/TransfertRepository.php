<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Transfert;
use App\Entity\Exemplaire;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Transfert>
 */
class TransfertRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Transfert::class);
    }

    /** @return list<Transfert> transferts non réceptionnés, les plus anciens d'abord */
    public function enCours(): array
    {
        return $this->createQueryBuilder('t')
            ->addSelect('x', 'e', 'o', 'd', 'a')
            ->join('t.exemplaire', 'x')
            ->join('x.edition', 'e')
            ->join('e.oeuvre', 'o')
            ->join('t.siteDepart', 'd')
            ->join('t.siteArrivee', 'a')
            ->where('t.recuLe IS NULL')
            ->orderBy('t.envoyeLe', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function enCoursPour(Exemplaire $exemplaire): ?Transfert
    {
        return $this->findOneBy(['exemplaire' => $exemplaire, 'recuLe' => null]);
    }
}
