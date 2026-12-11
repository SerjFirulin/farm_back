<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Cli;

use App\Catalog\Application\Import\L2oops\L2oopsListParser;
use App\Catalog\Application\Import\L2oops\L2oopsPageFetcher;
use App\Catalog\Application\Import\L2oops\L2oopsSourceException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lineage 2 import from l2oops.com. For now it only shows what the source announces; writing to the catalog is added later.
 */
#[AsCommand(name: 'app:import:l2oops', description: 'Shows the Lineage 2 servers announced on l2oops.com (nothing is written).')]
final class ImportL2oopsCommand extends Command
{
    public function __construct(
        private readonly L2oopsPageFetcher $fetcher,
        private readonly L2oopsListParser $parser,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $result = $this->parser->parse($this->fetcher->fetchMainPage());
        } catch (L2oopsSourceException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $rows = [];
        foreach ($result->records as $record) {
            $rows[] = [
                $record->sourceId,
                $record->name,
                $record->site ?? '-',
                $record->rate,
                $record->chronicle,
                $record->openingDate->format('Y-m-d'),
                implode(' / ', $record->sections),
            ];
        }
        $io->table(['id', 'Name', 'Site', 'Rate', 'Chronicle', 'Opening', 'Sections'], $rows);

        $withSite = \count(array_filter($result->records, static fn ($r): bool => null !== $r->site));
        $io->writeln(\sprintf(
            'Cards on the page: %d. Unique servers: %d. With site address: %d. Unreadable cards: %d.',
            $result->cardCount,
            \count($result->records),
            $withSite,
            \count($result->invalidCards),
        ));

        return Command::SUCCESS;
    }
}
