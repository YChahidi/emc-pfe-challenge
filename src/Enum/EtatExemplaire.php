<?php

declare(strict_types=1);

namespace App\Enum;

enum EtatExemplaire: string
{
    case BON = 'BON';
    case USE = 'USE';
    case ABIME = 'ABIME';

    public function libelle(): string
    {
        return match ($this) {
            self::BON => 'Bon état',
            self::USE => 'Usé',
            self::ABIME => 'Abîmé',
        };
    }
}
