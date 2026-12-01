<?php

declare(strict_types=1);

namespace App\Enum;

enum StatutExemplaire: string
{
    case DISPONIBLE = 'DISPONIBLE';
    case EMPRUNTE = 'EMPRUNTE';
    case MIS_DE_COTE = 'MIS_DE_COTE';
    case EN_TRANSIT = 'EN_TRANSIT';
    case PERDU = 'PERDU';
    case RETIRE = 'RETIRE';

    public function libelle(): string
    {
        return match ($this) {
            self::DISPONIBLE => 'Disponible',
            self::EMPRUNTE => 'Emprunté',
            self::MIS_DE_COTE => 'Mis de côté',
            self::EN_TRANSIT => 'En transit',
            self::PERDU => 'Perdu',
            self::RETIRE => 'Retiré du fonds',
        };
    }
}
