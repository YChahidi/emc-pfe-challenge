<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\TypeOeuvre;
use App\Repository\ExemplaireRepository;
use App\Repository\OeuvreRepository;
use App\Repository\PretRepository;

/**
 * Statistiques de circulation sur une période (jours inclus).
 *
 * Taux de rotation = prêts commencés sur la période / exemplaires du fonds (ni perdus ni retirés).
 * Le fonds est celui d'aujourd'hui : approximation acceptable tant que le fonds évolue peu.
 */
final readonly class Statistiques
{
    public function __construct(
        private PretRepository $prets,
        private ExemplaireRepository $exemplaires,
        private OeuvreRepository $oeuvres,
    ) {
    }

    /**
     * @return array{
     *     parType: list<array{libelle: string, prets: int, exemplaires: int, taux: float}>,
     *     parSite: list<array{libelle: string, prets: int, exemplaires: int, taux: float}>,
     *     total: array{prets: int, exemplaires: int, taux: float},
     *     plusEmpruntes: list<array{id: int, titre: string, type: TypeOeuvre, nombre: int}>,
     *     jamaisEmpruntes: array{total: int, oeuvres: list<array{id: int, titre: string, type: TypeOeuvre, exemplaires: int}>}
     * }
     */
    public function calculer(\DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        if ($du > $au) {
            throw new \InvalidArgumentException('La date de début doit précéder la date de fin.');
        }

        $pretsParType = $this->prets->compterParTypeEntre($du, $au);
        $fondsParType = $this->exemplaires->fondsParType();
        $parType = array_map(
            static fn (TypeOeuvre $type) => self::ligne($type->libelle(), $pretsParType[$type->value] ?? 0, $fondsParType[$type->value] ?? 0),
            TypeOeuvre::cases(),
        );

        $pretsParSite = $this->prets->compterParSiteEntre($du, $au);
        $parSite = [];
        foreach ($this->exemplaires->fondsParSite() as $site => $fonds) {
            $parSite[] = self::ligne($site, $pretsParSite[$site] ?? 0, $fonds);
        }

        $total = self::ligne('Total', array_sum($pretsParType), array_sum($fondsParType));

        return [
            'parType' => $parType,
            'parSite' => $parSite,
            'total' => ['prets' => $total['prets'], 'exemplaires' => $total['exemplaires'], 'taux' => $total['taux']],
            'plusEmpruntes' => $this->prets->plusEmpruntesEntre($du, $au),
            'jamaisEmpruntes' => $this->oeuvres->jamaisEmprunteesEntre($du, $au),
        ];
    }

    /** @return array{libelle: string, prets: int, exemplaires: int, taux: float} */
    private static function ligne(string $libelle, int $prets, int $exemplaires): array
    {
        return [
            'libelle' => $libelle,
            'prets' => $prets,
            'exemplaires' => $exemplaires,
            'taux' => 0 === $exemplaires ? 0.0 : round($prets / $exemplaires, 2),
        ];
    }
}
