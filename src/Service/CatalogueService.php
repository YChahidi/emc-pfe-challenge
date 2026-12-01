<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Oeuvre;
use App\Enum\StatutExemplaire;
use App\Repository\ExemplaireRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;

/** Informations publiques d'une œuvre : éditions, disponibilité par site, file d'attente. */
final readonly class CatalogueService
{
    public function __construct(
        private ExemplaireRepository $exemplaires,
        private ReservationRepository $reservations,
        private SiteRepository $sites,
    ) {
    }

    /**
     * @return array{
     *     parSite: list<array{site: string, fonds: int, disponibles: int}>,
     *     disponibles: int,
     *     fonds: int,
     *     enAttente: int,
     *     parEdition: array<int, array{fonds: int, disponibles: int}>
     * }
     */
    public function disponibilite(Oeuvre $oeuvre): array
    {
        $parSite = [];
        foreach ($this->sites->findBy([], ['nom' => 'ASC']) as $site) {
            $parSite[$site->getNom()] = ['site' => $site->getNom(), 'fonds' => 0, 'disponibles' => 0];
        }
        $parEdition = [];
        $disponibles = 0;
        $exemplaires = $this->exemplaires->auFondsPourOeuvre($oeuvre);

        foreach ($exemplaires as $exemplaire) {
            // Fonds : site propriétaire ; disponible : là où l'exemplaire se trouve en rayon.
            ++$parSite[$exemplaire->getSiteRattachement()->getNom()]['fonds'];
            $idEdition = (int) $exemplaire->getEdition()->getId();
            $parEdition[$idEdition] ??= ['fonds' => 0, 'disponibles' => 0];
            ++$parEdition[$idEdition]['fonds'];
            if (StatutExemplaire::DISPONIBLE === $exemplaire->getStatut()) {
                ++$parSite[$exemplaire->getSiteActuel()->getNom()]['disponibles'];
                ++$parEdition[$idEdition]['disponibles'];
                ++$disponibles;
            }
        }

        return [
            'parSite' => array_values($parSite),
            'disponibles' => $disponibles,
            'fonds' => \count($exemplaires),
            'enAttente' => $this->reservations->compterEnFilePour($oeuvre),
            'parEdition' => $parEdition,
        ];
    }
}
