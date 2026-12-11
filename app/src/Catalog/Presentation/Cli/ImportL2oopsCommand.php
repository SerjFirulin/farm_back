<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Cli;

use App\Catalog\Application\Import\L2oops\L2oopsImport;
use App\Catalog\Application\Import\L2oops\L2oopsImportReport;
use App\Catalog\Application\Import\L2oops\L2oopsSkipReason;
use App\Catalog\Application\Import\L2oops\L2oopsSourceException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lineage 2 import from l2oops.com. Without --execute nothing is written: the command shows what would be added.
 */
#[AsCommand(name: 'app:import:l2oops', description: 'Imports Lineage 2 servers announced on l2oops.com into the catalog (preview without --execute).')]
final class ImportL2oopsCommand extends Command
{
    public function __construct(
        private readonly L2oopsImport $import,
        private readonly string $reportDirectory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('execute', null, InputOption::VALUE_NONE, 'Write the servers to the catalog. Without it the command only shows the result.')
            ->addOption('placement-days', null, InputOption::VALUE_REQUIRED, 'Term of the standard placement of imported servers in days.', '365');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $days = filter_var($input->getOption('placement-days'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3650]]);
        if (false === $days) {
            $io->error('--placement-days must be an integer from 1 to 3650.');

            return Command::INVALID;
        }

        try {
            $report = $this->import->run((bool) $input->getOption('execute'), $days);
        } catch (L2oopsSourceException $e) {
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

    private function print(SymfonyStyle $io, L2oopsImportReport $report): void
    {
        $verb = $report->executed ? 'Added' : 'Would be added';
        $io->section($verb.': '.\count($report->added));
        $io->table(['Name', 'Site', 'Rate', 'Chronicle', 'Opening'], array_map(
            static fn ($r): array => [$r->name, $r->site, $r->rate, $r->chronicle, $r->openingDate->format('Y-m-d')],
            $report->added,
        ));

        $io->section('Skipped: '.\count($report->skipped));
        $io->table(['Name', 'Rate', 'Chronicle', 'Reason'], array_map(
            static fn (array $i): array => [$i['record']->name, $i['record']->rate, $i['record']->chronicle, $i['reason']->value],
            $report->skipped,
        ));

        $io->writeln(\sprintf('Cards on the page: %d. Found (unique announcements): %d. %s: %d. Skipped: %d.', $report->cardCount, $report->found, $verb, \count($report->added), \count($report->skipped)));
        foreach ($report->warnings as $warning) {
            $io->warning($warning->message());
        }
        foreach ($report->skippedByReason() as $code => $count) {
            $io->writeln(\sprintf('  %s: %d (%s)', $code, $count, L2oopsSkipReason::from($code)->description()));
        }
    }

    private function save(L2oopsImportReport $report): string
    {
        if (!is_dir($this->reportDirectory) && !mkdir($this->reportDirectory, 0o775, true) && !is_dir($this->reportDirectory)) {
            throw new \RuntimeException('Cannot create the report directory.');
        }

        $path = \sprintf('%s/l2oops-import-%s.json', $this->reportDirectory, $report->createdAt->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z'));
        file_put_contents($path, json_encode($report->toArray(), \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));

        return $path;
    }
}
