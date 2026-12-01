<?php

declare(strict_types=1);

namespace App\Enum;

enum TypePenalite: string
{
    case RETARD = 'RETARD';
    case PERTE = 'PERTE';
    case DEGRADATION = 'DEGRADATION';

    public function libelle(): string
    {
        return match ($this) {
            self::RETARD => 'Retard',
            self::PERTE => 'Perte',
            self::DEGRADATION => 'Dégradation',
        };
    }
}
