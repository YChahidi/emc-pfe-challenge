<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Story\AppStory;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Point d'entrée de `doctrine:fixtures:load` : délègue à la Story Foundry.
 *
 * En mode debug, le profiler Doctrine conserve chaque requête avec sa trace (~4 000 INSERT) :
 * on relève la limite mémoire pour ce chargement seulement. `--no-debug` est plus rapide.
 */
final class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        ini_set('memory_limit', '512M');
        AppStory::$seed = (int) ($_SERVER['FIXTURES_SEED'] ?? AppStory::SEED_PAR_DEFAUT);

        AppStory::load();
    }
}
