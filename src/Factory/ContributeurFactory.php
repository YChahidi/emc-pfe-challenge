<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Contributeur;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Contributeur> */
final class ContributeurFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Contributeur::class;
    }

    protected function defaults(): array
    {
        return [
            'nom' => self::faker()->lastName(),
            'prenom' => self::faker()->firstName(),
        ];
    }
}
