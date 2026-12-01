<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Exemplaire;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfert;
use App\Enum\MotifTransfert;
use App\Enum\StatutExemplaire;
use App\Enum\StatutReservation;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Décide du sort d'un exemplaire qui se libère (retour, réservation expirée ou annulée, réception) :
 * 1. le premier réservant en file est servi — même site : mis de côté 7 jours ; autre site : transfert ;
 * 2. sinon, l'exemplaire retourne à son site de rattachement s'il n'y est pas ;
 * 3. sinon, il redevient disponible.
 *
 * Ne gère pas de transaction : appelé depuis un service qui a déjà verrouillé l'exemplaire.
 */
final readonly class AttributionService
{
    public function __construct(
        private EntityManagerInterface $em,
        private ReservationRepository $reservations,
        private ReglesMetier $regles,
        private ClockInterface $horloge,
    ) {
    }

    /** L'exemplaire est physiquement sur son site actuel et n'est plus réservé à personne. */
    public function liberer(Exemplaire $exemplaire): void
    {
        $reservation = $this->reservations->premiereEnFile($exemplaire->getEdition()->getOeuvre());
        if (null !== $reservation) {
            $this->attribuer($reservation, $exemplaire);

            return;
        }

        if ($exemplaire->estHorsSiteRattachement()) {
            $this->envoyer($exemplaire, $exemplaire->getSiteRattachement(), MotifTransfert::RETOUR_SITE_ORIGINE);

            return;
        }

        $exemplaire->setStatut(StatutExemplaire::DISPONIBLE);
    }

    /** Attribue l'exemplaire à la réservation : mis de côté sur place, ou envoyé au site de retrait. */
    public function attribuer(Reservation $reservation, Exemplaire $exemplaire): void
    {
        $reservation->setExemplaire($exemplaire);

        if ($exemplaire->getSiteActuel() === $reservation->getSiteRetrait()) {
            $this->mettreDeCote($reservation, $exemplaire);

            return;
        }

        // La réservation reste EN_ATTENTE (exemplaire attribué) jusqu'à la réception du transfert.
        $this->envoyer($exemplaire, $reservation->getSiteRetrait(), MotifTransfert::RESERVATION);
    }

    /** Exemplaire présent au site de retrait : le délai de retrait démarre maintenant. */
    public function mettreDeCote(Reservation $reservation, Exemplaire $exemplaire): void
    {
        $exemplaire->setStatut(StatutExemplaire::MIS_DE_COTE);
        $reservation
            ->setExemplaire($exemplaire)
            ->setStatut(StatutReservation::A_RETIRER)
            ->setLimiteRetrait($this->horloge->now()->setTime(0, 0)->modify('+'.$this->regles->delaiRetraitJours.' days'));
    }

    private function envoyer(Exemplaire $exemplaire, Site $destination, MotifTransfert $motif): void
    {
        $exemplaire->setStatut(StatutExemplaire::EN_TRANSIT);
        $this->em->persist(new Transfert($exemplaire, $exemplaire->getSiteActuel(), $destination, $motif, $this->horloge->now()));
    }
}
