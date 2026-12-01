<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Pret;
use App\Entity\Adherent;
use App\Entity\Exemplaire;
use App\Entity\Oeuvre;
use Doctrine\ORM\QueryBuilder;
use App\Enum\TypeOeuvre;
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

    /** L'adhérent a-t-il en ce moment un exemplaire (n'importe quelle édition) de cette œuvre ? */
    public function adherentEmprunteOeuvre(Adherent $adherent, Oeuvre $oeuvre): bool
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->join('p.exemplaire', 'x')
            ->join('x.edition', 'e')
            ->where('p.adherent = :adherent')
            ->andWhere('p.retour IS NULL')
            ->andWhere('e.oeuvre = :oeuvre')
            ->setParameter('adherent', $adherent)
            ->setParameter('oeuvre', $oeuvre)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /** Prêt le plus récent d'un exemplaire (en cours ou rendu). */
    public function dernierPour(Exemplaire $exemplaire): ?Pret
    {
        return $this->findOneBy(['exemplaire' => $exemplaire], ['debut' => 'DESC', 'id' => 'DESC']);
    }

    /** @return list<Pret> prêts en cours d'un adhérent, échéance la plus proche d'abord */
    public function enCoursPour(Adherent $adherent): array
    {
        return $this->createQueryBuilder('p')
            ->addSelect('x', 'e', 'o')
            ->join('p.exemplaire', 'x')
            ->join('x.edition', 'e')
            ->join('e.oeuvre', 'o')
            ->where('p.adherent = :adherent')
            ->andWhere('p.retour IS NULL')
            ->setParameter('adherent', $adherent)
            ->orderBy('p.echeance', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<Pret> prêts rendus d'un adhérent, les plus récents d'abord */
    public function historiquePour(Adherent $adherent, int $limite = 100): array
    {
        return $this->createQueryBuilder('p')
            ->addSelect('x', 'e', 'o')
            ->join('p.exemplaire', 'x')
            ->join('x.edition', 'e')
            ->join('e.oeuvre', 'o')
            ->where('p.adherent = :adherent')
            ->andWhere('p.retour IS NOT NULL')
            ->setParameter('adherent', $adherent)
            ->orderBy('p.retour', 'DESC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();
    }

    // ——— Statistiques : prêts commencés entre $du et $au (jours inclus) ———

    /** @return array<string, int> valeur de TypeOeuvre => nombre de prêts */
    public function compterParTypeEntre(\DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        $lignes = $this->prisEntre($du, $au)
            ->select('o.type AS cle, COUNT(p.id) AS nombre')
            ->join('e.oeuvre', 'o')
            ->groupBy('o.type')
            ->getQuery()
            ->getArrayResult();

        return array_column(array_map(static fn (array $l) => ['cle' => $l['cle']->value, 'nombre' => (int) $l['nombre']], $lignes), 'nombre', 'cle');
    }

    /** @return array<string, int> nom du site de rattachement => nombre de prêts */
    public function compterParSiteEntre(\DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        $lignes = $this->prisEntre($du, $au)
            ->select('s.nom AS cle, COUNT(p.id) AS nombre')
            ->join('x.siteRattachement', 's')
            ->groupBy('s.id')
            ->getQuery()
            ->getArrayResult();

        return array_map('intval', array_column($lignes, 'nombre', 'cle'));
    }

    /** @return list<array{id: int, titre: string, type: TypeOeuvre, nombre: int}> œuvres les plus empruntées */
    public function plusEmpruntesEntre(\DateTimeImmutable $du, \DateTimeImmutable $au, int $limite = 10): array
    {
        $lignes = $this->prisEntre($du, $au)
            ->select('o.id AS id, o.titre AS titre, o.type AS type, COUNT(p.id) AS nombre')
            ->join('e.oeuvre', 'o')
            ->groupBy('o.id')
            ->orderBy('nombre', 'DESC')
            ->addOrderBy('o.titre', 'ASC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $l) => ['id' => (int) $l['id'], 'titre' => $l['titre'], 'type' => $l['type'], 'nombre' => (int) $l['nombre']], $lignes);
    }

    private function prisEntre(\DateTimeImmutable $du, \DateTimeImmutable $au): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->join('p.exemplaire', 'x')
            ->join('x.edition', 'e')
            ->where('p.debut >= :du')
            ->andWhere('p.debut < :lendemain')
            ->setParameter('du', $du->setTime(0, 0))
            ->setParameter('lendemain', $au->setTime(0, 0)->modify('+1 day'));
    }
}
