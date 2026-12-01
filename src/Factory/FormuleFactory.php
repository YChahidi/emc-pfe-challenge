<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Formule;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Formule> */
final class FormuleFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Formule::class;
    }

    protected function defaults(): array
    {
        return [
            'nom' => 'Formule '.self::faker()->unique()->word(),
            'maxPrets' => 5,
            'dureePretJours' => 21,
            'maxProlongations' => 1,
            'maxReservations' => 3,
            'prixAnnuel' => '100.00',
        ];
    }
}
