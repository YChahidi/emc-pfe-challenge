<?php

declare(strict_types=1);

/*
 * Processus auxiliaire de ConcurrenceEmpruntTest (pas un test PHPUnit) :
 *   php tests/Concurrence/emprunter.php <adherentId> <exemplaireId> <depart (timestamp en µs)>
 * Démarre le noyau en environnement de test (sa propre connexion MySQL), attend l'instant de départ
 * commun puis tente l'emprunt. Affiche une ligne JSON : {"ok":true} ou {"ok":false,"message":"…"}.
 */

use App\Entity\Adherent;
use App\Entity\Exemplaire;
use App\Exception\RegleMetierException;
use App\Kernel;
use App\Service\PretService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
(new Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');

[, $adherentId, $exemplaireId, $depart] = $argv;
$kernel = new Kernel('test', false);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container'); // accès aux services privés, comme KernelTestCase
$em = $container->get(EntityManagerInterface::class);
$adherent = $em->find(Adherent::class, (int) $adherentId);
$exemplaire = $em->find(Exemplaire::class, (int) $exemplaireId);
$em->getConnection()->executeQuery('SELECT 1'); // connexion ouverte avant le départ

// Barrière : les deux processus partent au même instant.
while (($attente = (int) $depart - (int) (microtime(true) * 1_000_000)) > 0) {
    usleep(min($attente, 1000));
}

try {
    $container->get(PretService::class)->emprunter($adherent, $exemplaire);
    echo json_encode(['ok' => true]), "\n";
} catch (RegleMetierException $e) {
    echo json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE), "\n";
}
