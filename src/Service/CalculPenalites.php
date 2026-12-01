<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Exemplaire;

/** Montants des pénalités (docs/DECISIONS.md). */
final readonly class CalculPenalites
{
    public function __construct(private ReglesMetier $regles)
    {
    }

    /** 0,50 MAD par jour de retard, plafonné au prix de remplacement. « 0.00 » sans retard. */
    public function retard(int $joursDeRetard, Exemplaire $exemplaire): string
    {
        $parJour = Montant::enCentimes($this->regles->penaliteRetardParJour);
        $plafond = Montant::enCentimes($exemplaire->getPrixRemplacement());

        return Montant::depuisCentimes(min(max(0, $joursDeRetard) * $parJour, $plafond));
    }

    /** Une perte coûte le prix de remplacement. */
    public function perte(Exemplaire $exemplaire): string
    {
        return Montant::depuisCentimes(Montant::enCentimes($exemplaire->getPrixRemplacement()));
    }
}
