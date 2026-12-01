<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Oeuvre;
use App\Enum\TypeOeuvre;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Oeuvre> */
final class OeuvreFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Oeuvre::class;
    }

    protected function defaults(): array
    {
        return [
            'titre' => rtrim(self::faker()->sentence(3), '.'),
            'type' => TypeOeuvre::LIVRE,
            'resume' => self::faker()->optional(0.8)->paragraph(),
        ];
    }
}
