<?php

declare(strict_types=1);

namespace App\Enum;

enum StatutReservation: string
{
    case EN_ATTENTE = 'EN_ATTENTE';
    case A_RETIRER = 'A_RETIRER';
    case HONOREE = 'HONOREE';
    case ANNULEE = 'ANNULEE';
    case EXPIREE = 'EXPIREE';

    public function libelle(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'En attente',
            self::A_RETIRER => 'À retirer',
            self::HONOREE => 'Honorée',
            self::ANNULEE => 'Annulée',
            self::EXPIREE => 'Expirée',
        };
    }
}
