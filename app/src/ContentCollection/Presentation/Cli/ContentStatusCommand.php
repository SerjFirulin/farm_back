<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Cli;

use App\ContentCollection\Application\CollectionSchedule;
use App\ContentCollection\Application\CollectionStatus;
use App\ContentCollection\Domain\Model\CollectionRun;
use App\Shared\Domain\Pagination\PageRequest;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:content:status', description: 'Shows the content collection switches, the next run and the latest runs (read only).')]
final class ContentStatusCommand extends Command
{
    private const int LATEST_RUNS = 10;

    public function __construct(
        private readonly CollectionStatus $status,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $state = $this->status->current();
        $moscow = new \DateTimeZone(CollectionSchedule::TIMEZONE);

        $io->writeln(\sprintf('Collection: %s. Schedule: %s (%s).', $state->enabled ? 'on' : 'off', implode(', ', CollectionSchedule::TIMES), CollectionSchedule::TIMEZONE));
        $io->writeln('Next run: '.(null === $state->nextRunAt ? '—' : $state->nextRunAt->setTimezone($moscow)->format('Y-m-d H:i T')));
        $io->writeln('Running now: '.(null === $state->runningRun ? '—' : '#'.$state->runningRun->id()));
        // Whether the key is set, never the key itself.
        $io->writeln(\sprintf(
            'AI service: %s, model %s, key set: %s, address: %s, requests today: %d of %d (per run %d), settings valid: %s.',
            $state->ai->provider,
            $state->ai->model,
            $state->ai->keyConfigured ? 'yes' : 'no',
            $state->ai->defaultEndpoint ? 'default' : 'replaced',
            $state->ai->callsToday,
            $state->ai->callsPerDay,
            $state->ai->callsPerRun,
            $state->ai->configValid ? 'yes' : 'no',
        ));

        $sectionRows = [];

        foreach ($state->sections as $section) {
            $last = $section->lastRun;
            $pausedSince = $section->paused?->pausedSince();
            $sectionRows[] = [
                $section->section->code(),
                $section->section->name(),
                ($section->enabled ? 'on' : 'off').(null === $pausedSince ? '' : ', paused since '.$pausedSince->setTimezone($moscow)->format('Y-m-d H:i')),
                null === $last ? '—' : \sprintf('#%d %s, +%d, ~%d', $last->run()->id(), $last->status()->value, $last->added(), $last->changed()),
                null === $section->notice ? '' : $section->notice->reason->code,
            ];
        }

        $io->table(['Section', 'Name', 'Switch', 'Last run', 'Notice'], $sectionRows);

        $runRows = array_map(static fn (CollectionRun $run): array => [
            $run->id(),
            $run->startedAt()->setTimezone($moscow)->format('Y-m-d H:i:s'),
            $run->trigger()->value.($run->isDryRun() ? ', dry' : ''),
            $run->status()->value.(null === $run->reason() ? '' : ': '.$run->reason()->value),
            $run->added(),
            $run->skipped(),
        ], $this->status->runs(new PageRequest(1, self::LATEST_RUNS), null)->items);

        $io->table(['Run', 'Started (Moscow)', 'Trigger', 'Result', 'Added', 'Skipped'], $runRows);

        return Command::SUCCESS;
    }
}
