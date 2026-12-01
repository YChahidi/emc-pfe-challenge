<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Edition;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Edition> */
final class EditionFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Edition::class;
    }

    protected function defaults(): array
    {
        return [
            'oeuvre' => OeuvreFactory::new(),
            'isbn' => self::faker()->unique()->isbn13(),
            'editeur' => self::faker()->randomElement(['Gallimard', 'Seuil', 'Le Fennec', 'La Croisée des Chemins', 'Actes Sud', 'Le Livre de Poche']),
            'annee' => self::faker()->numberBetween(1960, 2025),
            'langue' => 'fre',
        ];
    }
}
