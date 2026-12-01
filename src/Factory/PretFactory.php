<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Pret;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Pret> */
final class PretFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Pret::class;
    }

    protected function defaults(): array
    {
        $debut = new \DateTimeImmutable('-5 days 10:00');

        return [
            'adherent' => AdherentFactory::new(),
            'exemplaire' => ExemplaireFactory::new(),
            'debut' => $debut,
            'echeance' => $debut->modify('+21 days midnight'),
        ];
    }

    /** `retour` et `nbProlongations` n'ont pas de setter : on les force pour décrire un historique. */
    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::withConstructor()->alwaysForce('retour', 'nbProlongations'));
    }
}
