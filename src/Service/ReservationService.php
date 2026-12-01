<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Adherent;
use App\Entity\Oeuvre;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Enum\StatutReservation;
use App\Exception\RegleMetierException;
use App\Repository\ExemplaireRepository;
use App\Repository\PretRepository;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class ReservationService
{
    public function __construct(
        private EntityManagerInterface $em,
        private TransactionMetier $transaction,
        private EligibiliteAdherent $eligibilite,
        private ReservationRepository $reservations,
        private PretRepository $prets,
        private ExemplaireRepository $exemplaires,
        private AttributionService $attribution,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * Réserve une œuvre (n'importe quel exemplaire), à retirer au site choisi.
     *
     * Règles : abonnement actif, impayés sous le seuil, quota de réservations de la formule,
     * œuvre ni déjà empruntée ni déjà réservée par l'adhérent.
     * Si un exemplaire est disponible, il est attribué tout de suite : mis de côté s'il est
     * au site de retrait, sinon envoyé par transfert (un exemplaire du site de retrait est préféré).
     *
     * @throws RegleMetierException
     */
    public function reserver(Adherent $adherent, Oeuvre $oeuvre, Site $siteRetrait): Reservation
    {
        return $this->transaction->executer(function () use ($adherent, $oeuvre, $siteRetrait): Reservation {
            $this->em->refresh($adherent, LockMode::PESSIMISTIC_WRITE);
            $maintenant = $this->horloge->now();

            $this->eligibilite->verifier($adherent, $maintenant);
            if ($this->reservations->compterActivesPour($adherent) >= $adherent->getFormule()->getMaxReservations()) {
                throw RegleMetierException::quotaReservationsAtteint($adherent);
            }
            if ($this->prets->adherentEmprunteOeuvre($adherent, $oeuvre)) {
                throw RegleMetierException::oeuvreDejaEmpruntee($oeuvre);
            }
            if ($this->reservations->aUneReservationActive($adherent, $oeuvre)) {
                throw RegleMetierException::oeuvreDejaReservee($oeuvre);
            }

            $reservation = new Reservation($adherent, $oeuvre, $siteRetrait, $maintenant);
            $this->em->persist($reservation);
            $this->em->flush(); // la nouvelle réservation doit être visible dans la file

            // Exemplaires disponibles : chacun sert le premier de la file (normalement la nouvelle réservation).
            foreach ($this->exemplaires->disponiblesPourOeuvre($oeuvre, $siteRetrait) as $exemplaire) {
                if (null !== $reservation->getExemplaire()) {
                    break;
                }
                $this->attribution->liberer($exemplaire);
                $this->em->flush();
            }

            return $reservation;
        });
    }

    /**
     * Annule une réservation en file, en transit ou à retirer. Un exemplaire mis de côté
     * passe au réservant suivant ; un exemplaire en transit sera réattribué à sa réception.
     *
     * @throws RegleMetierException
     */
    public function annuler(Reservation $reservation): void
    {
        $exemplaire = $reservation->getExemplaire();

        $this->transaction->executer(function () use ($reservation, $exemplaire): void {
            if (null !== $exemplaire) {
                $this->em->refresh($exemplaire, LockMode::PESSIMISTIC_WRITE);
            }
            $this->em->refresh($reservation);

            $statut = $reservation->getStatut();
            if (!$reservation->estActive()) {
                throw RegleMetierException::reservationNonAnnulable($statut);
            }

            $reservation->setStatut(StatutReservation::ANNULEE);
            if (StatutReservation::A_RETIRER === $statut && null !== $exemplaire) {
                $this->attribution->liberer($exemplaire);
            }
        }, $exemplaire);
    }

    /**
     * Passe en EXPIREE les réservations dont le délai de retrait est dépassé, et propose
     * chaque exemplaire au réservant suivant (sinon disponible, ou retour à son site).
     * Une transaction par réservation : une erreur n'annule pas les autres.
     *
     * @return int nombre de réservations expirées
     */
    public function expirer(): int
    {
        $aujourdhui = $this->horloge->now()->setTime(0, 0);
        $expirees = 0;

        foreach ($this->reservations->trouverARetirerExpirees($aujourdhui) as $reservation) {
            $exemplaire = $reservation->getExemplaire();
            $expirees += $this->transaction->executer(function () use ($reservation, $exemplaire, $aujourdhui): int {
                if (null !== $exemplaire) {
                    $this->em->refresh($exemplaire, LockMode::PESSIMISTIC_WRITE);
                }
                $this->em->refresh($reservation);
                // Relu sous verrou : retirée ou annulée entre-temps ?
                if (StatutReservation::A_RETIRER !== $reservation->getStatut() || $reservation->getLimiteRetrait() >= $aujourdhui) {
                    return 0;
                }

                $reservation->setStatut(StatutReservation::EXPIREE);
                if (null !== $exemplaire) {
                    $this->attribution->liberer($exemplaire);
                }

                return 1;
            }, $exemplaire);
        }

        return $expirees;
    }
}
