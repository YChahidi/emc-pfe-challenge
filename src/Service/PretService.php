<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Adherent;
use App\Entity\Exemplaire;
use App\Entity\Pret;
use App\Entity\Reservation;
use App\Enum\StatutExemplaire;
use App\Enum\StatutReservation;
use App\Exception\RegleMetierException;
use App\Repository\PretRepository;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class PretService
{
    public function __construct(
        private EntityManagerInterface $em,
        private TransactionMetier $transaction,
        private EligibiliteAdherent $eligibilite,
        private PretRepository $prets,
        private ReservationRepository $reservations,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * Prête un exemplaire à un adhérent.
     *
     * Règles : abonnement actif, impayés sous le seuil, quota de la formule, exemplaire DISPONIBLE
     * ou MIS_DE_COTE pour cet adhérent (sa réservation est alors honorée).
     * Verrou pessimiste (SELECT … FOR UPDATE) sur l'adhérent puis l'exemplaire : deux emprunts
     * simultanés du même exemplaire, ou deux emprunts du même adhérent, sont sérialisés.
     *
     * @throws RegleMetierException
     */
    public function emprunter(Adherent $adherent, Exemplaire $exemplaire): Pret
    {
        return $this->transaction->executer(function () use ($adherent, $exemplaire): Pret {
            // refresh() relit la ligne en base avec le verrou : on décide sur l'état réel, pas sur celui en mémoire.
            $this->em->refresh($adherent, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($exemplaire, LockMode::PESSIMISTIC_WRITE);
            $maintenant = $this->horloge->now();

            $this->eligibilite->verifier($adherent, $maintenant);
            if ($this->prets->compterEnCoursPour($adherent) >= $adherent->getFormule()->getMaxPrets()) {
                throw RegleMetierException::quotaPretsAtteint($adherent);
            }

            $oeuvre = $exemplaire->getEdition()->getOeuvre();
            $reservation = match ($exemplaire->getStatut()) {
                StatutExemplaire::DISPONIBLE => $this->reservations->trouverEnFilePour($adherent, $oeuvre),
                StatutExemplaire::MIS_DE_COTE => $this->reservationMiseDeCotePour($adherent, $exemplaire),
                default => throw RegleMetierException::exemplaireIndisponible($exemplaire),
            };
            // L'adhérent obtient l'œuvre qu'il attendait : sa réservation est honorée.
            $reservation?->setExemplaire($exemplaire)->setStatut(StatutReservation::HONOREE);

            $pret = new Pret(
                $adherent,
                $exemplaire,
                $maintenant,
                $maintenant->setTime(0, 0)->modify('+'.$adherent->getFormule()->getDureePretJours().' days'),
            );
            $exemplaire->setStatut(StatutExemplaire::EMPRUNTE);
            $this->em->persist($pret);

            return $pret;
        }, $exemplaire);
    }

    private function reservationMiseDeCotePour(Adherent $adherent, Exemplaire $exemplaire): Reservation
    {
        $reservation = $this->reservations->trouverARetirerPour($exemplaire);
        if (null === $reservation || $reservation->getAdherent() !== $adherent) {
            throw RegleMetierException::exemplaireMisDeCotePourUnAutre($exemplaire);
        }

        return $reservation;
    }
}
