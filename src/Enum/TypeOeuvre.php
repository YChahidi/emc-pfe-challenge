<?php

declare(strict_types=1);

namespace App\Enum;

enum TypeOeuvre: string
{
    case LIVRE = 'LIVRE';
    case BD = 'BD';
    case DVD = 'DVD';

    public function libelle(): string
    {
        return match ($this) {
            self::LIVRE => 'Livre',
            self::BD => 'Bande dessinée',
            self::DVD => 'DVD',
        };
    }
}
