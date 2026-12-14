<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Cli;

use App\Catalog\Application\SeasonCard\SeasonCardChangesParser;
use App\Catalog\Application\SeasonCard\SeasonCardResult;
use App\Catalog\Application\SeasonCard\SeasonCardState;
use App\Catalog\Application\SeasonCard\SeasonCardUpdate;
use App\Catalog\Application\SeasonCard\SeasonCardWarning;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * T-140: the content duty moves the season card to the officially announced opening. See SeasonCardUpdate.
 */
#[AsCommand(
    name: 'app:season-card:update',
    description: 'Changes the opening date, time (Moscow) and description of existing season cards from a JSON file. Repeatable: the same data changes nothing.',
)]
final class UpdateSeasonCardCommand extends Command
{
    private const string FORMAT_TEXT = 'text';
    private const string FORMAT_JSON = 'json';

    public function __construct(
        private readonly SeasonCardChangesParser $parser,
        private readonly SeasonCardUpdate $update,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'Path to the JSON file {"cards": [{game, group, opening_date, opening_time, description?}]}')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Check the file and show what would change (before and after), write nothing')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: "text" or "json"', self::FORMAT_TEXT);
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
            return $this->fail($io, $output, $json, [\sprintf('Cannot read the file "%s".', \is_string($file) ? $file : '')]);
        }

        try {
            $decoded = json_decode($contents, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            return $this->fail($io, $output, $json, ['The file is not valid JSON: '.$exception->getMessage()]);
        }

        $parsed = $this->parser->parse($decoded);

        if ([] !== $parsed['errors']) {
            return $this->fail($io, $output, $json, $parsed['errors']);
        }

        $dryRun = (bool) $input->getOption('dry-run');
        $report = $this->update->run($parsed['changes'], $dryRun);

        if ([] !== $report->errors) {
            return $this->fail($io, $output, $json, $report->errors);
        }

        if ($json) {
            $output->writeln(json_encode(
                ['dry_run' => $dryRun, 'cards' => array_map($this->card(...), $report->cards)],
                \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES,
            ));

            return Command::SUCCESS;
        }

        foreach ($report->cards as $card) {
            $this->writeCard($io, $card);
        }

        if ($dryRun) {
            $io->note('Dry run: nothing was written');
        }

        return Command::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function card(SeasonCardResult $card): array
    {
        return [
            'game' => $card->gameSlug,
            'group' => $card->groupCode,
            'server_id' => $card->serverId,
            'result' => $card->outcome->value,
            'before' => $this->state($card->before),
            'after' => $this->state($card->after),
            'warnings' => array_map(static fn (SeasonCardWarning $warning): string => $warning->value, $card->warnings),
        ];
    }

    /**
     * @return array{opening_date: string|null, opening_time: string|null, description: array{0: string|null, 1: string|null}|null}
     */
    private function state(SeasonCardState $state): array
    {
        $description = $state->description?->toArray();

        return [
            'opening_date' => $state->openingDate,
            'opening_time' => $state->openingTime,
            'description' => null === $description ? null : [$description['ru'] ?? null, $description['en'] ?? null],
        ];
    }

    private function writeCard(SymfonyStyle $io, SeasonCardResult $card): void
    {
        $io->writeln(\sprintf('%s / %s, server %d: %s', $card->gameSlug, $card->groupCode, $card->serverId, $card->outcome->value));

        $fields = [
            'opening_date' => [$card->before->openingDate, $card->after->openingDate],
            'opening_time' => [$card->before->openingTime, $card->after->openingTime],
        ];

        foreach ($fields as $field => [$before, $after]) {
            $io->writeln(\sprintf('  %s: %s', $field, $before === $after ? ($after ?? '—').' (unchanged)' : ($before ?? '—').' → '.($after ?? '—')));
        }

        $sameDescription = $card->before->description?->toArray() === $card->after->description?->toArray();
        $io->writeln('  description: '.($sameDescription ? 'unchanged' : 'changed (see --format=json for the texts)'));

        foreach ($card->warnings as $warning) {
            $io->writeln('  warning: '.$warning->value.' — the card is not shown on the site');
        }
    }

    /**
     * @param list<string> $errors
     */
    private function fail(SymfonyStyle $io, OutputInterface $output, bool $json, array $errors): int
    {
        if ($json) {
            $output->writeln(json_encode(['errors' => $errors], \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));

            return Command::FAILURE;
        }

        $io->error('Nothing was written. Errors:');
        $io->listing($errors);

        return Command::FAILURE;
    }
}
