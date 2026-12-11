<?php

declare(strict_types=1);

namespace App\Maintenance\Presentation\Cli;

use App\Maintenance\Application\CleanupCriteria;
use App\Maintenance\Application\CleanupReport;
use App\Maintenance\Application\TestDataCleanup;
use App\Shared\Domain\Exception\DomainRuleViolation;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:cleanup:test-data',
    description: 'Deletes test servers, groups, news, content blocks, media and visitors. Shows the list only, unless --execute is given.',
)]
final class CleanupTestDataCommand extends Command
{
    private const string DEFAULT_BEFORE = '2026-12-11T00:00:00+03:00';

    private const string DEFAULT_GAME = 'poe2';

    public function __construct(
        private readonly TestDataCleanup $cleanup,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('before', null, InputOption::VALUE_REQUIRED, 'Only records created before this moment are deleted (ISO 8601, with timezone)', self::DEFAULT_BEFORE)
            ->addOption('keep-game', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Slug of a game whose servers and groups are kept (repeatable)', [self::DEFAULT_GAME])
            ->addOption('execute', null, InputOption::VALUE_NONE, 'Write a backup and delete. Without it nothing is changed');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $before = $input->getOption('before');
        $keepGame = $input->getOption('keep-game');
        $slugs = \is_array($keepGame) ? array_values(array_filter($keepGame, \is_string(...))) : [];

        if (!\is_string($before) || [] === $slugs) {
            $io->error('Options --before and --keep-game are required.');

            return Command::INVALID;
        }

        try {
            $criteria = new CleanupCriteria(new \DateTimeImmutable($before), $slugs);
        } catch (\DateMalformedStringException) {
            $io->error(\sprintf('Invalid --before value "%s". Use ISO 8601, for example 2026-12-11T00:00:00+03:00.', $before));

            return Command::INVALID;
        }

        try {
            if (!(bool) $input->getOption('execute')) {
                $this->print($io, $this->cleanup->preview($criteria));
                $io->note('Dry run: nothing was changed. Add --execute to write a backup and delete.');

                return Command::SUCCESS;
            }

            $result = $this->cleanup->run($criteria);
        } catch (DomainRuleViolation $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $this->print($io, $result->report);
        $io->success(\sprintf('Deleted. Backup: %s', $result->backupPath));

        return Command::SUCCESS;
    }

    private function print(SymfonyStyle $io, CleanupReport $report): void
    {
        $sections = [
            'Test games' => $report->games,
            'Servers' => $report->servers,
            'Server groups' => $report->serverGroups,
            'News' => $report->news,
            'Content blocks' => $report->contentBlocks,
            'Media files' => $report->media,
        ];

        foreach ($sections as $title => $items) {
            $io->section(\sprintf('%s to delete: %d', $title, \count($items)));
            $io->listing($items);
        }

        $io->definitionList(
            ['Visitors to delete (with tokens)' => (string) $report->users],
            ['Placements to delete' => (string) $report->placements],
            ['Attribute templates of test games to delete' => (string) $report->attributeTemplates],
            ['SEO entries of test games to delete' => (string) $report->seoEntries],
            ['Server likes to delete' => (string) $report->serverLikes],
            ['News likes to delete' => (string) $report->newsLikes],
        );

        $io->section('Left after cleanup');
        $io->definitionList(...array_map(
            static fn (string $table, int $count): array => [$table => (string) $count],
            array_keys($report->kept),
            $report->kept,
        ));
    }
}
