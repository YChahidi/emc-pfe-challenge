<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Transfert;
use App\Enum\MotifTransfert;
use App\Exception\RegleMetierException;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class TransfertService
{
    public function __construct(
        private EntityManagerInterface $em,
        private TransactionMetier $transaction,
        private ReservationRepository $reservations,
        private AttributionService $attribution,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * Enregistre l'arrivée d'un exemplaire au site de destination.
     *
     * - Transfert pour une réservation encore valable : l'exemplaire est mis de côté et le délai
     *   de retrait de 7 jours démarre maintenant (pas à l'envoi).
     * - Réservation annulée pendant le trajet : l'exemplaire est réattribué (réservant suivant,
     *   sinon retour à son site de rattachement, sinon disponible).
     * - Rééquilibrage : le site d'arrivée devient le site de rattachement.
     *
     * @throws RegleMetierException
     */
    public function receptionner(Transfert $transfert): void
    {
        $exemplaire = $transfert->getExemplaire();

        $this->transaction->executer(function () use ($transfert, $exemplaire): void {
            $this->em->refresh($exemplaire, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($transfert);
            if (!$transfert->estEnCours()) {
                throw RegleMetierException::transfertDejaReceptionne($transfert->getRecuLe() ?? $this->horloge->now());
            }

            $transfert->enregistrerReception($this->horloge->now());
            $exemplaire->setSiteActuel($transfert->getSiteArrivee());

            if (MotifTransfert::REEQUILIBRAGE === $transfert->getMotif()) {
                $exemplaire->setSiteRattachement($transfert->getSiteArrivee());
            }

            $reservation = MotifTransfert::RESERVATION === $transfert->getMotif()
                ? $this->reservations->trouverEnAttenteAttribueeA($exemplaire)
                : null;

            if (null !== $reservation && $reservation->getSiteRetrait() === $transfert->getSiteArrivee()) {
                $this->attribution->mettreDeCote($reservation, $exemplaire);
            } else {
                $this->attribution->liberer($exemplaire);
            }
        }, $exemplaire);
    }
}
