<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Oeuvre;
use App\Entity\Edition;
use App\Enum\TypeOeuvre;
use Doctrine\ORM\Tools\Pagination\Paginator;
use App\Entity\Pret;
use App\Entity\Exemplaire;
use App\Enum\StatutExemplaire;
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

    /**
     * Œuvres du fonds (au moins un exemplaire ni perdu ni retiré) sans aucun prêt commencé entre $du et $au.
     *
     * @return array{total: int, oeuvres: list<array{id: int, titre: string, type: TypeOeuvre, exemplaires: int}>}
     */
    public function jamaisEmprunteesEntre(\DateTimeImmutable $du, \DateTimeImmutable $au, int $limite = 50): array
    {
        $qb = $this->createQueryBuilder('o')
            ->select('o.id AS id, o.titre AS titre, o.type AS type, COUNT(x.id) AS exemplaires')
            ->join(Edition::class, 'e', 'WITH', 'e.oeuvre = o')
            ->join(Exemplaire::class, 'x', 'WITH', 'x.edition = e AND x.statut NOT IN (:horsFonds)')
            ->where('NOT EXISTS (
                SELECT 1 FROM '.Pret::class.' p JOIN p.exemplaire px JOIN px.edition pe
                WHERE pe.oeuvre = o AND p.debut >= :du AND p.debut < :lendemain
            )')
            ->setParameter('horsFonds', [StatutExemplaire::PERDU, StatutExemplaire::RETIRE])
            ->setParameter('du', $du->setTime(0, 0))
            ->setParameter('lendemain', $au->setTime(0, 0)->modify('+1 day'))
            ->groupBy('o.id')
            ->orderBy('o.titre', 'ASC');

        $toutes = $qb->getQuery()->getArrayResult();

        return [
            'total' => \count($toutes),
            'oeuvres' => array_map(
                static fn (array $l) => ['id' => (int) $l['id'], 'titre' => $l['titre'], 'type' => $l['type'], 'exemplaires' => (int) $l['exemplaires']],
                \array_slice($toutes, 0, $limite),
            ),
        ];
    }
}
