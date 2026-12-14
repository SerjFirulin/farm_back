<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Cli;

use App\Catalog\Application\Import\SeasonCards\SeasonCardsDataException;
use App\Catalog\Application\Import\SeasonCards\SeasonCardsImport;
use App\Catalog\Application\Import\SeasonCards\SeasonCardsImportReport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Creates the season cards of app/data/games/season-cards.json. Without --execute nothing is written: the command shows what would be done.
 */
#[AsCommand(name: 'app:import:season-cards', description: 'Creates the card of the current season (group, server, placement) for the games of the data file (preview without --execute).')]
final class ImportSeasonCardsCommand extends Command
{
    public function __construct(
        private readonly SeasonCardsImport $import,
        private readonly string $defaultDataFile,
        private readonly string $reportDirectory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('execute', null, InputOption::VALUE_NONE, 'Write the cards to the catalog. Without it the command only shows the result.')
            ->addOption('placement-days', null, InputOption::VALUE_REQUIRED, 'Term of the placement of a new card in days.', '365')
            ->addOption('file', null, InputOption::VALUE_REQUIRED, 'Data file of the season cards.', $this->defaultDataFile);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $file = $input->getOption('file');
        if (!\is_string($file) || '' === $file) {
            $io->error('--file must be a path.');

            return Command::INVALID;
        }

        $days = filter_var($input->getOption('placement-days'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => SeasonCardsImport::MAX_PLACEMENT_DAYS]]);
        if (false === $days) {
            $io->error(\sprintf('--placement-days must be an integer from 1 to %d.', SeasonCardsImport::MAX_PLACEMENT_DAYS));

            return Command::INVALID;
        }

        try {
            $report = $this->import->run($file, (bool) $input->getOption('execute'), $days);
        } catch (SeasonCardsDataException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->section(\sprintf('%s: %d card(s)%s', $report->executed ? 'Created' : 'Would be created', \count($report->created), [] === $report->created ? '' : ' ('.implode(', ', $report->created).')'));
        if ([] !== $report->created) {
            $io->writeln('Placement until: '.$report->expiresAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i').' UTC');
        }
        $io->writeln(\sprintf('Group exists, not touched: %d%s', \count($report->unchanged), [] === $report->unchanged ? '' : ' ('.implode(', ', $report->unchanged).')'));

        if ($report->executed && [] !== $report->created) {
            $io->writeln('Report file: '.$this->save($report));
        } elseif ($report->executed) {
            $io->writeln('Nothing was created, the report file is not written.');
        } else {
            $io->note('Preview: nothing was written. Run with --execute to create the cards.');
        }

        return Command::SUCCESS;
    }

    private function save(SeasonCardsImportReport $report): string
    {
        if (!is_dir($this->reportDirectory) && !mkdir($this->reportDirectory, 0o775, true) && !is_dir($this->reportDirectory)) {
            throw new \RuntimeException('Cannot create the report directory.');
        }

        $path = \sprintf('%s/season-cards-import-%s.json', $this->reportDirectory, $report->createdAt->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z'));
        file_put_contents($path, json_encode($report->toArray(), \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));

        return $path;
    }
}
