<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Oeuvre;
use App\Entity\Edition;
use App\Enum\TypeOeuvre;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Oeuvre>
 */
class OeuvreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Oeuvre::class);
    }

    public const CHAMPS_RECHERCHE = ['tout', 'titre', 'auteur', 'isbn'];

    /**
     * Recherche publique : texte dans le titre, le nom d'un contributeur ou l'ISBN (selon $champ),
     * filtrée par type, triée par titre. La collation MySQL ignore la casse et les accents.
     *
     * @return Paginator<Oeuvre>
     */
    public function rechercher(?string $texte, string $champ = 'tout', ?TypeOeuvre $type = null, int $page = 1, int $parPage = 20): Paginator
    {
        $qb = $this->createQueryBuilder('o')
            ->distinct()
            ->orderBy('o.titre', 'ASC')
            ->addOrderBy('o.id', 'ASC');

        $texte = trim((string) $texte);
        if ('' !== $texte) {
            $qb->leftJoin('o.editions', 'e')
                ->leftJoin('e.contributions', 'c')
                ->leftJoin('c.contributeur', 'p');
            $isbn = Edition::normaliserIsbn($texte);
            $conditions = match ($champ) {
                'titre' => ['o.titre LIKE :texte'],
                'auteur' => ['p.nom LIKE :texte', 'p.prenom LIKE :texte', "CONCAT(COALESCE(p.prenom, ''), ' ', p.nom) LIKE :texte"],
                'isbn' => ['e.isbn = :isbn'],
                default => ['o.titre LIKE :texte', 'p.nom LIKE :texte', "CONCAT(COALESCE(p.prenom, ''), ' ', p.nom) LIKE :texte", 'e.isbn = :isbn'],
            };
            $qb->andWhere($qb->expr()->orX(...$conditions));
            if ('isbn' !== $champ) {
                $qb->setParameter('texte', '%'.addcslashes($texte, '%_').'%');
            }
            if (\in_array($champ, ['isbn', 'tout'], true)) {
                $qb->setParameter('isbn', $isbn ?? '');
            }
        }
        if (null !== $type) {
            $qb->andWhere('o.type = :type')->setParameter('type', $type);
        }

        $qb->setFirstResult(($page - 1) * $parPage)->setMaxResults($parPage);

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }
}
