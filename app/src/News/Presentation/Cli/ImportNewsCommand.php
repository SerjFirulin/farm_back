<?php

declare(strict_types=1);

namespace App\News\Presentation\Cli;

use App\News\Application\Import\NewsImporter;
use App\News\Application\Import\NewsImportOutcome;
use App\News\Application\Import\NewsImportParser;
use App\News\Application\Import\NewsImportRecord;
use App\News\Application\Import\NewsImportResult;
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
    description: 'Loads published news from a JSON file. Repeatable: news is recognized by its key; a record whose source_url is already linked by any news is skipped.',
)]
final class ImportNewsCommand extends Command
{
    private const string FORMAT_TEXT = 'text';
    private const string FORMAT_JSON = 'json';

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
            ->addOption('update', null, InputOption::VALUE_NONE, 'Overwrite the data of news loaded earlier; without it they are skipped')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: "text" (counters) or "json" (result of every record with news_id)', self::FORMAT_TEXT);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $format = $input->getOption('format');

        if (self::FORMAT_TEXT !== $format && self::FORMAT_JSON !== $format) {
            $io->error('--format must be "text" or "json".');

            return Command::INVALID;
        }

        $json = self::FORMAT_JSON === $format;
        $file = $input->getArgument('file');
        $contents = \is_string($file) && is_file($file) ? file_get_contents($file) : false;

        if (false === $contents) {
            return $this->fileError($io, $output, $json, \sprintf('Cannot read the file "%s".', \is_string($file) ? $file : ''));
        }

        try {
            $decoded = json_decode($contents, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            return $this->fileError($io, $output, $json, 'The file is not valid JSON: '.$exception->getMessage());
        }

        $parsed = $this->parser->parse($decoded);
        $dryRun = (bool) $input->getOption('dry-run');

        if ([] !== $parsed['errors']) {
            return $this->fail($io, $output, $json, $parsed['errors']);
        }

        $result = $this->importer->import($parsed['entries'], (bool) $input->getOption('update'), $dryRun);

        if ([] !== $result->errors) {
            return $this->fail($io, $output, $json, $result->errors);
        }

        if ($json) {
            $output->writeln($this->encode($this->report($result, $dryRun)));

            return Command::SUCCESS;
        }

        $io->writeln(\sprintf(
            'Created: %d, updated: %d, skipped: %d',
            $result->count(NewsImportOutcome::Created),
            $result->count(NewsImportOutcome::Updated),
            $result->notWritten(),
        ));

        if ($dryRun) {
            $io->note('Dry run: nothing was written');
        }

        return Command::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function report(NewsImportResult $result, bool $dryRun): array
    {
        $totals = [];

        foreach (NewsImportOutcome::cases() as $outcome) {
            $totals[$outcome->value] = $result->count($outcome);
        }

        return [
            'dry_run' => $dryRun,
            'records' => array_map(static fn (NewsImportRecord $record): array => [
                'key' => $record->key,
                'source_url' => $record->sourceUrl,
                'result' => $record->outcome->value,
                'news_id' => $record->newsId,
            ], $result->records),
            'totals' => $totals,
        ];
    }

    /**
     * @param list<string> $errors
     */
    private function fail(SymfonyStyle $io, OutputInterface $output, bool $json, array $errors): int
    {
        if ($json) {
            $output->writeln($this->encode(['errors' => $errors]));

            return Command::FAILURE;
        }

        $io->error('Nothing was written. Errors:');
        $io->listing($errors);

        return Command::FAILURE;
    }

    /**
     * The file cannot be read or decoded: one message, as before T-140 in the text output.
     */
    private function fileError(SymfonyStyle $io, OutputInterface $output, bool $json, string $error): int
    {
        if ($json) {
            $output->writeln($this->encode(['errors' => [$error]]));

            return Command::FAILURE;
        }

        $io->error($error);

        return Command::FAILURE;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function encode(array $data): string
    {
        return json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }
}
