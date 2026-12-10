<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Cli;

use App\Catalog\Application\Expiration\ExpireEndedPlacements;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Manual run of the job that the scheduler executes every minute.
 */
#[AsCommand(name: 'app:placements:expire', description: 'Disables placements whose term has ended and clears the catalog cache.')]
final class ExpirePlacementsCommand extends Command
{
    public function __construct(
        private readonly ExpireEndedPlacements $expireEndedPlacements,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $disabled = $this->expireEndedPlacements->run();
        (new SymfonyStyle($input, $output))->success(\sprintf('Disabled placements: %d.', $disabled));

        return Command::SUCCESS;
    }
}
