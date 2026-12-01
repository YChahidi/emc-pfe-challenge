<?php

declare(strict_types=1);

namespace App\Exception;

use App\Entity\Adherent;
use App\Entity\Exemplaire;
use App\Entity\Oeuvre;
use App\Entity\Pret;
use App\Enum\StatutReservation;
use App\Service\Montant;

/**
 * Refus d'une opération par une règle métier. Le message, en français, s'adresse à l'utilisateur
 * (bibliothécaire ou adhérent) et peut être affiché tel quel par l'interface.
 */
final class RegleMetierException extends \DomainException
{
    // ——— Adhérent ———

    public static function abonnementExpire(Adherent $adherent): self
    {
        return new self(\sprintf(
            "L'abonnement de %s a expiré le %s : renouvelez-le pour emprunter ou réserver.",
            $adherent->getNomComplet(),
            $adherent->getFinAbonnement()->format('d/m/Y'),
        ));
    }

    public static function penalitesImpayees(Adherent $adherent, string $total, string $seuil): self
    {
        return new self(\sprintf(
            '%s doit %s MAD de pénalités impayées : au-delà de %s MAD, les prêts et les réservations sont bloqués.',
            $adherent->getNomComplet(),
            Montant::affichage($total),
            Montant::affichage($seuil),
        ));
    }

    // ——— Emprunt ———

    public static function quotaPretsAtteint(Adherent $adherent): self
    {
        return new self(\sprintf(
            '%s a déjà %d prêts en cours, le maximum de la formule « %s ».',
            $adherent->getNomComplet(),
            $adherent->getFormule()->getMaxPrets(),
            $adherent->getFormule()->getNom(),
        ));
    }

    public static function exemplaireIndisponible(Exemplaire $exemplaire): self
    {
        return new self(\sprintf(
            "L'exemplaire %s n'est pas disponible (statut : %s).",
            $exemplaire->getCodeBarre(),
            mb_strtolower($exemplaire->getStatut()->libelle()),
        ));
    }

    public static function exemplaireMisDeCotePourUnAutre(Exemplaire $exemplaire): self
    {
        return new self(\sprintf("L'exemplaire %s est mis de côté pour un autre adhérent.", $exemplaire->getCodeBarre()));
    }

    public static function operationConcurrente(?Exemplaire $exemplaire = null): self
    {
        return new self(null === $exemplaire
            ? 'Une autre opération est en cours sur ce dossier : réessayez dans un instant.'
            : \sprintf("L'exemplaire %s est en cours de traitement sur un autre poste : réessayez dans un instant.", $exemplaire->getCodeBarre()));
    }

    // ——— Retour, prolongation, perte ———

    public static function aucunPretEnCours(Exemplaire $exemplaire): self
    {
        return new self(\sprintf("L'exemplaire %s n'est pas en prêt : il n'y a pas de retour à enregistrer.", $exemplaire->getCodeBarre()));
    }

    public static function pretDejaClos(Pret $pret): self
    {
        return new self(\sprintf(
            'Le prêt de %s est déjà clos (rendu le %s).',
            $pret->getExemplaire()->getCodeBarre(),
            $pret->getRetour()?->format('d/m/Y'),
        ));
    }

    public static function prolongationPretEnRetard(Pret $pret, int $joursDeRetard): self
    {
        return new self(\sprintf(
            'Prolongation impossible : le prêt de %s a %d jour%s de retard (échéance du %s).',
            $pret->getExemplaire()->getCodeBarre(),
            $joursDeRetard,
            $joursDeRetard > 1 ? 's' : '',
            $pret->getEcheance()->format('d/m/Y'),
        ));
    }

    public static function prolongationMaximumAtteint(Pret $pret): self
    {
        $max = $pret->getAdherent()->getFormule()->getMaxProlongations();

        return new self(\sprintf(
            'Prolongation impossible : ce prêt a déjà été prolongé %d fois, le maximum de la formule « %s ».',
            $max,
            $pret->getAdherent()->getFormule()->getNom(),
        ));
    }

    public static function prolongationOeuvreReservee(Oeuvre $oeuvre): self
    {
        return new self(\sprintf('Prolongation impossible : « %s » est réservé par un autre adhérent.', $oeuvre->getTitre()));
    }

    public static function montantDegradationInvalide(Exemplaire $exemplaire): self
    {
        return new self(\sprintf(
            'Le montant de la dégradation doit être positif et ne pas dépasser le prix de remplacement de %s (%s MAD).',
            $exemplaire->getCodeBarre(),
            Montant::affichage($exemplaire->getPrixRemplacement()),
        ));
    }

    // ——— Réservation ———

    public static function quotaReservationsAtteint(Adherent $adherent): self
    {
        return new self(\sprintf(
            '%s a déjà %d réservations en cours, le maximum de la formule « %s ».',
            $adherent->getNomComplet(),
            $adherent->getFormule()->getMaxReservations(),
            $adherent->getFormule()->getNom(),
        ));
    }

    public static function oeuvreDejaEmpruntee(Oeuvre $oeuvre): self
    {
        return new self(\sprintf('Vous avez déjà « %s » en prêt : inutile de le réserver.', $oeuvre->getTitre()));
    }

    public static function oeuvreDejaReservee(Oeuvre $oeuvre): self
    {
        return new self(\sprintf('Vous avez déjà une réservation en cours pour « %s ».', $oeuvre->getTitre()));
    }

    public static function reservationNonAnnulable(StatutReservation $statut): self
    {
        return new self(\sprintf('Cette réservation ne peut plus être annulée (statut : %s).', mb_strtolower($statut->libelle())));
    }

    // ——— Transfert ———

    public static function transfertDejaReceptionne(\DateTimeImmutable $recuLe): self
    {
        return new self(\sprintf('Ce transfert a déjà été réceptionné le %s.', $recuLe->format('d/m/Y à H:i')));
    }
}
