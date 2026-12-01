<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Exemplaire;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Exemplaire> */
final class ExemplaireFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Exemplaire::class;
    }

    protected function defaults(): array
    {
        return [
            'codeBarre' => 'EX-'.self::faker()->unique()->numerify('######'),
            'edition' => EditionFactory::new(),
            'siteRattachement' => SiteFactory::new(),
            'prixRemplacement' => number_format(self::faker()->numberBetween(8, 36) * 5, 2, '.', ''),
        ];
    }
}
