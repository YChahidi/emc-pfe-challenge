<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Transfert;
use App\Enum\MotifTransfert;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Transfert> */
final class TransfertFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Transfert::class;
    }

    protected function defaults(): array
    {
        return [
            'exemplaire' => ExemplaireFactory::new(),
            'siteDepart' => SiteFactory::new(),
            'siteArrivee' => SiteFactory::new(),
            'motif' => MotifTransfert::RESERVATION,
            'envoyeLe' => new \DateTimeImmutable('-1 day 09:00'),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::withConstructor()->alwaysForce('recuLe'));
    }
}
