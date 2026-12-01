<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Reservation;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Reservation> */
final class ReservationFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Reservation::class;
    }

    protected function defaults(): array
    {
        return [
            'adherent' => AdherentFactory::new(),
            'oeuvre' => OeuvreFactory::new(),
            'siteRetrait' => SiteFactory::new(),
            'creeeLe' => new \DateTimeImmutable('-2 days'),
        ];
    }
}
