<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Cli;

use App\Catalog\Application\Import\Games\GamesDataException;
use App\Catalog\Application\Import\Games\GamesImport;
use App\Catalog\Application\Import\Games\GamesImportReport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Creates the games of app/data/games/games.json. Without --execute nothing is written: the command shows what would be done.
 * With --update the logo, SEO texts and description of existing games are overwritten where they differ from the file.
 */
#[AsCommand(name: 'app:import:games', description: 'Creates the games with logos, characteristic templates, groups, SEO and descriptions from the data file (preview without --execute).')]
final class ImportGamesCommand extends Command
{
    public function __construct(
        private readonly GamesImport $import,
        private readonly string $defaultDataFile,
        private readonly string $reportDirectory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('execute', null, InputOption::VALUE_NONE, 'Write the games to the catalog. Without it the command only shows the result.')
            ->addOption('update', null, InputOption::VALUE_NONE, 'Also overwrite the logo, SEO texts and description of existing games where they differ. Templates, groups and servers are never changed.')
            ->addOption('file', null, InputOption::VALUE_REQUIRED, 'Data file of the games.', $this->defaultDataFile);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $file = $input->getOption('file');
        if (!\is_string($file) || '' === $file) {
            $io->error('--file must be a path.');

            return Command::INVALID;
        }

        try {
            $report = $this->import->run($file, (bool) $input->getOption('execute'), (bool) $input->getOption('update'));
        } catch (GamesDataException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->section(($report->executed ? 'Created' : 'Would be created').': '.\count($report->created).' game(s)');
        $this->parts($io, $report->created);

        if ([] !== $report->updated || (bool) $input->getOption('update')) {
            $io->section(($report->executed ? 'Updated' : 'Would be updated').': '.\count($report->updated).' game(s)');
            $this->parts($io, $report->updated);
        }

        $io->writeln(\sprintf('Complete already: %d%s', \count($report->unchanged), [] === $report->unchanged ? '' : ' ('.implode(', ', $report->unchanged).')'));

        if ($report->executed && $report->hasChanges()) {
            $io->writeln('Report file: '.$this->save($report));
            $io->writeln('The catalog and SEO cache tags are reset by the run.');
        } elseif ($report->executed) {
            $io->writeln('Nothing was created or updated, the report file is not written.');
        } else {
            $io->note('Preview: nothing was written. Run with --execute to create the games.');
        }

        return Command::SUCCESS;
    }

    /**
     * @param array<string, list<string>> $parts
     */
    private function parts(SymfonyStyle $io, array $parts): void
    {
        $io->table(['Game', 'Parts'], array_map(
            static fn (string $slug, array $list): array => [$slug, implode(', ', $list)],
            array_keys($parts),
            $parts,
        ));
    }

    private function save(GamesImportReport $report): string
    {
        if (!is_dir($this->reportDirectory) && !mkdir($this->reportDirectory, 0o775, true) && !is_dir($this->reportDirectory)) {
            throw new \RuntimeException('Cannot create the report directory.');
        }

        $path = \sprintf('%s/games-import-%s.json', $this->reportDirectory, $report->createdAt->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z'));
        file_put_contents($path, json_encode($report->toArray(), \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));

        return $path;
    }
}
