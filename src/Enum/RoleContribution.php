<?php

declare(strict_types=1);

namespace App\Enum;

enum RoleContribution: string
{
    case AUTEUR = 'AUTEUR';
    case TRADUCTEUR = 'TRADUCTEUR';
    case ILLUSTRATEUR = 'ILLUSTRATEUR';
    case REALISATEUR = 'REALISATEUR';

    public function libelle(): string
    {
        return match ($this) {
            self::AUTEUR => 'Auteur',
            self::TRADUCTEUR => 'Traducteur',
            self::ILLUSTRATEUR => 'Illustrateur',
            self::REALISATEUR => 'Réalisateur',
        };
    }
}
