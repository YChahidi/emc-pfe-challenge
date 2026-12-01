<?php

declare(strict_types=1);

namespace App\Enum;

enum MotifTransfert: string
{
    case RESERVATION = 'RESERVATION';
    case RETOUR_SITE_ORIGINE = 'RETOUR_SITE_ORIGINE';
    case REEQUILIBRAGE = 'REEQUILIBRAGE';

    public function libelle(): string
    {
        return match ($this) {
            self::RESERVATION => 'Réservation',
            self::RETOUR_SITE_ORIGINE => 'Retour au site d\'origine',
            self::REEQUILIBRAGE => 'Rééquilibrage',
        };
    }
}
