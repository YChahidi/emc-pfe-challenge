<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Valeurs paramétrables des règles métier (docs/DECISIONS.md), définies dans config/services.yaml.
 */
final readonly class ReglesMetier
{
    public function __construct(
        /** Pénalité de retard, par jour et par document. */
        #[Autowire('%app.regles.penalite_retard_par_jour%')]
        public string $penaliteRetardParJour,
        /** Au-delà de ce total d'impayés (strictement), prêts et réservations sont bloqués. */
        #[Autowire('%app.regles.seuil_blocage_impayes%')]
        public string $seuilBlocageImpayes,
        /** Nombre de jours pour retirer un document mis de côté. */
        #[Autowire('%app.regles.delai_retrait_jours%')]
        public int $delaiRetraitJours,
    ) {
    }
}
