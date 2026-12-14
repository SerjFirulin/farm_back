<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Cli;

use App\Catalog\Application\Import\MonitoringCs2\Cs2ImportItem;
use App\Catalog\Application\Import\MonitoringCs2\Cs2ImportReport;
use App\Catalog\Application\Import\MonitoringCs2\Cs2SkipReason;
use App\Catalog\Application\Import\MonitoringCs2\Cs2SourceException;
use App\Catalog\Application\Import\MonitoringCs2\MonitoringCs2Import;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Counter-Strike 2 import from the monitoringcs2.com public API. Without --execute nothing is written: the command shows what would be added.
 */
#[AsCommand(name: 'app:import:monitoringcs2', description: 'Imports Counter-Strike 2 servers from the monitoringcs2.com public API into the catalog (preview without --execute).')]
final class ImportMonitoringCs2Command extends Command
{
    public function __construct(
        private readonly MonitoringCs2Import $import,
        private readonly string $reportDirectory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('execute', null, InputOption::VALUE_NONE, 'Write the servers to the catalog. Without it the command only shows the result.')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'How many servers of the source rating to take, 1-500 (one request).', '100')
            ->addOption('placement-days', null, InputOption::VALUE_REQUIRED, 'Term of the standard placement of imported servers in days.', '365');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $limit = filter_var($input->getOption('limit'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => MonitoringCs2Import::MAX_LIMIT]]);
        if (false === $limit) {
            $io->error(\sprintf('--limit must be an integer from 1 to %d.', MonitoringCs2Import::MAX_LIMIT));

            return Command::INVALID;
        }
        $days = filter_var($input->getOption('placement-days'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3650]]);
        if (false === $days) {
            $io->error('--placement-days must be an integer from 1 to 3650.');

            return Command::INVALID;
        }

        try {
            $report = $this->import->run((bool) $input->getOption('execute'), $limit, $days);
        } catch (Cs2SourceException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $this->print($io, $report);
        if ($report->executed && [] !== $report->added) {
            $io->writeln('Report file: '.$this->save($report));
        } elseif ($report->executed) {
            $io->writeln('Nothing was added, the report file is not written.');
        } else {
            $io->note('Preview: nothing was written. Run with --execute to add the servers.');
        }

        return Command::SUCCESS;
    }

    private function print(SymfonyStyle $io, Cs2ImportReport $report): void
    {
        $verb = $report->executed ? 'Added' : 'Would be added';
        $io->section($verb.': '.\count($report->added));
        $io->table(['Name', 'Address', 'Mode', 'Country', 'Slots'], array_map(
            // Names come from the source: "<...>" in them must not be read as console formatting tags.
            static fn (Cs2ImportItem $item): array => array_map(
                static fn (string $value): string => OutputFormatter::escape($value),
                [$item->record->name, $item->record->address, implode(', ', $item->modes), $item->country ?? '', (string) ($item->record->slots ?? '')],
            ),
            $report->added,
        ));

        $skipped = \count($report->skipped) + \count($report->invalid);
        $io->section('Skipped: '.$skipped);
        $io->writeln(\sprintf('Received: %d of the requested %d. %s: %d. Skipped: %d.', $report->received, $report->limit, $verb, \count($report->added), $skipped));
        foreach ($report->skippedByReason() as $code => $count) {
            $io->writeln(\sprintf('  %s: %d (%s)', $code, $count, Cs2SkipReason::from($code)->description()));
        }
        foreach ($report->newOptions as $field => $values) {
            $io->writeln(OutputFormatter::escape(\sprintf('New options of "%s": %s', $field, implode(', ', $values))));
        }
        foreach ($report->warnings as $warning) {
            // SymfonyStyle::warning() escapes the message itself.
            $io->warning($warning);
        }
    }

    private function save(Cs2ImportReport $report): string
    {
        if (!is_dir($this->reportDirectory) && !mkdir($this->reportDirectory, 0o775, true) && !is_dir($this->reportDirectory)) {
            throw new \RuntimeException('Cannot create the report directory.');
        }

        $path = \sprintf('%s/monitoringcs2-import-%s.json', $this->reportDirectory, $report->createdAt->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z'));
        file_put_contents($path, json_encode($report->toArray(), \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));

        return $path;
    }
}
