<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Penalite;
use App\Enum\TypePenalite;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Penalite> */
final class PenaliteFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Penalite::class;
    }

    protected function defaults(): array
    {
        return [
            'adherent' => AdherentFactory::new(),
            'type' => TypePenalite::RETARD,
            'montant' => '2.50',
            'creeeLe' => new \DateTimeImmutable('-1 day'),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::withConstructor()->alwaysForce('payee'));
    }
}
