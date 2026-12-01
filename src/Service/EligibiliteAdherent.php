<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Adherent;
use App\Exception\RegleMetierException;
use App\Repository\PenaliteRepository;

/**
 * Conditions communes aux nouveaux prêts et aux réservations (docs/DECISIONS.md) :
 * abonnement en cours et impayés ne dépassant pas le seuil de blocage.
 * Les retours, eux, restent toujours possibles.
 */
final readonly class EligibiliteAdherent
{
    public function __construct(
        private PenaliteRepository $penalites,
        private ReglesMetier $regles,
    ) {
    }

    /** @throws RegleMetierException */
    public function verifier(Adherent $adherent, \DateTimeImmutable $le): void
    {
        if (!$adherent->abonnementActifLe($le)) {
            throw RegleMetierException::abonnementExpire($adherent);
        }

        $impaye = $this->penalites->totalImpayePour($adherent);
        if (Montant::enCentimes($impaye) > Montant::enCentimes($this->regles->seuilBlocageImpayes)) {
            throw RegleMetierException::penalitesImpayees($adherent, $impaye, $this->regles->seuilBlocageImpayes);
        }
    }
}
