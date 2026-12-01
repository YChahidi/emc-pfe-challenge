<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Pret;
use App\Entity\Reservation;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Un adhérent n'accède qu'à ses propres prêts et réservations (protection contre l'IDOR :
 * changer l'identifiant dans l'URL ne donne pas accès au dossier d'un autre).
 *
 * @extends Voter<string, Pret|Reservation>
 */
final class ProprietaireVoter extends Voter
{
    public const PROPRIETAIRE = 'PROPRIETAIRE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::PROPRIETAIRE === $attribute && ($subject instanceof Pret || $subject instanceof Reservation);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        $adherent = $user instanceof User ? $user->getAdherent() : null;

        return null !== $adherent && $subject->getAdherent() === $adherent;
    }
}
