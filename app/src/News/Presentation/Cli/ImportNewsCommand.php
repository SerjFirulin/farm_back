<?php

declare(strict_types=1);

namespace App\News\Presentation\Cli;

use App\News\Application\Import\NewsImporter;
use App\News\Application\Import\NewsImportParser;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'app:news:import',
    description: 'Loads published news from a JSON file. Repeatable: news is recognized by its key.',
)]
final class ImportNewsCommand extends Command
{
    public function __construct(
        private readonly NewsImportParser $parser,
        private readonly NewsImporter $importer,
        #[Autowire('%kernel.project_dir%/data/news/news.json')]
        private readonly string $defaultFile,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::OPTIONAL, 'Path to the JSON file', $this->defaultFile)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Check the file and show what would be done, write nothing')
            ->addOption('update', null, InputOption::VALUE_NONE, 'Overwrite the data of news loaded earlier; without it they are skipped');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $file = $input->getArgument('file');
        $contents = \is_string($file) && is_file($file) ? file_get_contents($file) : false;

        if (false === $contents) {
            $io->error(\sprintf('Cannot read the file "%s".', \is_string($file) ? $file : ''));

            return Command::FAILURE;
        }

        try {
            $decoded = json_decode($contents, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $io->error('The file is not valid JSON: '.$exception->getMessage());

            return Command::FAILURE;
        }

        $parsed = $this->parser->parse($decoded);
        $dryRun = (bool) $input->getOption('dry-run');

        if ([] !== $parsed['errors']) {
            return $this->fail($io, $parsed['errors']);
        }

        $result = $this->importer->import($parsed['entries'], (bool) $input->getOption('update'), $dryRun);

        if ([] !== $result->errors) {
            return $this->fail($io, $result->errors);
        }

        $io->writeln(\sprintf('Created: %d, updated: %d, skipped: %d', $result->created, $result->updated, $result->skipped));

        if ($dryRun) {
            $io->note('Dry run: nothing was written');
        }

        return Command::SUCCESS;
    }

    /**
     * @param list<string> $errors
     */
    private function fail(SymfonyStyle $io, array $errors): int
    {
        $io->error('Nothing was written. Errors:');
        $io->listing($errors);

        return Command::FAILURE;
    }
}
