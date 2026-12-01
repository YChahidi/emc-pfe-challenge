<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\ReservationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * À lancer chaque jour (cron), par exemple à 0 h 05 :
 *   5 0 * * * php /chemin/bin/console app:reservations:expirer --no-interaction
 */
#[AsCommand(
    name: 'app:reservations:expirer',
    description: 'Expire les réservations non retirées à temps et passe chaque exemplaire au réservant suivant.',
)]
final class ExpirerReservationsCommand extends Command
{
    public function __construct(private readonly ReservationService $reservations)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $nombre = $this->reservations->expirer();

        (new SymfonyStyle($input, $output))->success(match ($nombre) {
            0 => 'Aucune réservation expirée.',
            1 => '1 réservation expirée.',
            default => "$nombre réservations expirées.",
        });

        return Command::SUCCESS;
    }
}
