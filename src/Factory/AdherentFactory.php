<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Adherent;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Adherent> */
final class AdherentFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Adherent::class;
    }

    protected function defaults(): array
    {
        return [
            'numeroCarte' => 'C-'.self::faker()->unique()->numerify('######'),
            'nom' => self::faker()->lastName(),
            'prenom' => self::faker()->firstName(),
            'formule' => FormuleFactory::new(),
            'finAbonnement' => new \DateTimeImmutable('+6 months'),
        ];
    }
}
