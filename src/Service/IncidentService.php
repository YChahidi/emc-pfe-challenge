<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Penalite;
use App\Entity\Pret;
use App\Enum\EtatExemplaire;
use App\Enum\StatutExemplaire;
use App\Enum\TypePenalite;
use App\Exception\RegleMetierException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Incidents sur un exemplaire prêté : perte et dégradation. */
final readonly class IncidentService
{
    public function __construct(
        private EntityManagerInterface $em,
        private TransactionMetier $transaction,
        private CalculPenalites $calcul,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * Déclare perdu l'exemplaire d'un prêt en cours : le prêt est clos à la date de déclaration,
     * l'exemplaire passe PERDU et l'adhérent doit le prix de remplacement (pas de pénalité de
     * retard en plus : elle est de toute façon plafonnée à ce prix).
     *
     * @throws RegleMetierException
     */
    public function declarerPerte(Pret $pret): Penalite
    {
        $exemplaire = $pret->getExemplaire();

        return $this->transaction->executer(function () use ($pret, $exemplaire): Penalite {
            $this->em->refresh($exemplaire, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($pret);
            if (!$pret->estEnCours()) {
                throw RegleMetierException::pretDejaClos($pret);
            }
            $maintenant = $this->horloge->now();

            $pret->enregistrerRetour($maintenant);
            $exemplaire->setStatut(StatutExemplaire::PERDU);
            $penalite = new Penalite($pret->getAdherent(), TypePenalite::PERTE, $this->calcul->perte($exemplaire), $maintenant, $pret);
            $this->em->persist($penalite);

            return $penalite;
        }, $exemplaire);
    }

    /**
     * Constate une dégradation imputable à l'emprunteur d'un prêt (en cours ou rendu) :
     * pénalité du montant fixé par le bibliothécaire (positif, au plus le prix de remplacement)
     * et exemplaire noté ABIME. Le statut ne change pas : le retirer du fonds est une autre décision.
     *
     * @throws RegleMetierException
     */
    public function declarerDegradation(Pret $pret, string $montant): Penalite
    {
        $exemplaire = $pret->getExemplaire();

        return $this->transaction->executer(function () use ($pret, $exemplaire, $montant): Penalite {
            $this->em->refresh($exemplaire, LockMode::PESSIMISTIC_WRITE);
            try {
                $centimes = Montant::enCentimes($montant);
            } catch (\InvalidArgumentException) {
                throw RegleMetierException::montantDegradationInvalide($exemplaire);
            }
            if ($centimes <= 0 || $centimes > Montant::enCentimes($exemplaire->getPrixRemplacement())) {
                throw RegleMetierException::montantDegradationInvalide($exemplaire);
            }

            $exemplaire->setEtat(EtatExemplaire::ABIME);
            $penalite = new Penalite($pret->getAdherent(), TypePenalite::DEGRADATION, Montant::depuisCentimes($centimes), $this->horloge->now(), $pret);
            $this->em->persist($penalite);

            return $penalite;
        }, $exemplaire);
    }
}
