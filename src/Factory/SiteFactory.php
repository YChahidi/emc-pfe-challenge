<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Site;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Site> */
final class SiteFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Site::class;
    }

    protected function defaults(): array
    {
        return [
            'nom' => 'Médiathèque '.self::faker()->unique()->city(),
            'adresse' => self::faker()->streetAddress().', Agadir',
        ];
    }
}
