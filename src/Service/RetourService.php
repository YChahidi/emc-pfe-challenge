<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Exemplaire;
use App\Entity\Penalite;
use App\Entity\Pret;
use App\Entity\Site;
use App\Enum\TypePenalite;
use App\Exception\RegleMetierException;
use App\Repository\PretRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class RetourService
{
    public function __construct(
        private EntityManagerInterface $em,
        private TransactionMetier $transaction,
        private PretRepository $prets,
        private CalculPenalites $calcul,
        private AttributionService $attribution,
        private ClockInterface $horloge,
    ) {
    }

    /**
     * Enregistre le retour d'un exemplaire, déposé au site $siteDeRetour (n'importe lequel du réseau).
     *
     * Clôt le prêt, crée la pénalité de retard éventuelle, puis sert le premier réservant
     * ou renvoie l'exemplaire vers son site de rattachement. Toujours possible, même si
     * l'abonnement a expiré ou si l'adhérent a des impayés.
     *
     * @throws RegleMetierException
     */
    public function rendre(Exemplaire $exemplaire, Site $siteDeRetour): Pret
    {
        return $this->transaction->executer(function () use ($exemplaire, $siteDeRetour): Pret {
            $this->em->refresh($exemplaire, LockMode::PESSIMISTIC_WRITE);
            $pret = $this->prets->trouverEnCoursPour($exemplaire) ?? throw RegleMetierException::aucunPretEnCours($exemplaire);
            $maintenant = $this->horloge->now();

            $pret->enregistrerRetour($maintenant);
            $jours = $pret->joursDeRetardLe($maintenant);
            if ($jours > 0) {
                $this->em->persist(new Penalite($pret->getAdherent(), TypePenalite::RETARD, $this->calcul->retard($jours, $exemplaire), $maintenant, $pret));
            }

            $exemplaire->setSiteActuel($siteDeRetour);
            $this->attribution->liberer($exemplaire);

            return $pret;
        }, $exemplaire);
    }
}
