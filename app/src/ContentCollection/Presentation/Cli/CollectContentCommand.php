<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Cli;

use App\ContentCollection\Application\ContentCollector;
use App\ContentCollection\Domain\Model\CollectionRun;
use App\ContentCollection\Domain\Model\ItemChange;
use App\ContentCollection\Domain\Model\RunStatus;
use App\ContentCollection\Domain\Model\RunTrigger;
use App\ContentCollection\Presentation\Http\Response\RunDetailsView;
use App\Shared\Application\Exception\NotFound;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Manual run of content collection: the same run as by the schedule, recorded with the trigger "manual".
 */
#[AsCommand(name: 'app:content:collect', description: 'Runs content collection now: all enabled sections or the given ones, optionally without writing.')]
final class CollectContentCommand extends Command
{
    public function __construct(
        private readonly ContentCollector $collector,
        private readonly SerializerInterface $serializer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('section', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only this section (code); repeat for several')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Read the sources and report, write nothing to the catalog')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output: "table" or "json" (the run as in the admin API)', 'table');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $format = $input->getOption('format');

        if (!\in_array($format, ['table', 'json'], true)) {
            $io->error('Option --format must be "table" or "json".');

            return Command::INVALID;
        }

        /** @var list<string> $codes */
        $codes = $input->getOption('section');

        try {
            $run = $this->collector->collect(RunTrigger::Manual, (bool) $input->getOption('dry-run'), [] === $codes ? null : $codes);
        } catch (NotFound $exception) {
            $io->error($exception->getMessage());

            return Command::INVALID;
        }

        if ('json' === $format) {
            $output->writeln($this->serializer->serialize(
                RunDetailsView::fromRun($run),
                'json',
                [AbstractObjectNormalizer::PRESERVE_EMPTY_OBJECTS => true, 'json_encode_options' => \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRETTY_PRINT],
            ));
        } else {
            $this->printRun($io, $run);
        }

        return \in_array($run->status(), [RunStatus::Ok, RunStatus::Skipped], true) ? Command::SUCCESS : Command::FAILURE;
    }

    private function printRun(SymfonyStyle $io, CollectionRun $run): void
    {
        $io->writeln(\sprintf(
            'Run %d%s: %s%s. Added %d, changed %d, skipped %d.',
            $run->id(),
            $run->isDryRun() ? ' (dry run, nothing written)' : '',
            $run->status()->value,
            null === $run->reason() ? '' : ' — '.$run->reason()->text($run->blockingRunId()),
            $run->added(),
            $run->changed(),
            $run->skipped(),
        ));

        foreach ($run->sections() as $section) {
            $io->section(\sprintf('%s (%s): %s', $section->name(), $section->code(), $section->status()->value));

            if (null !== $section->reason()) {
                $io->writeln($section->reason()->text.(null === $section->detail() ? '' : ' ('.$section->detail().')'));
            }

            foreach ($section->warnings() as $warning) {
                $io->writeln('Warning: '.$warning->text.(null === $warning->detail ? '' : ' ('.$warning->detail.')'));
            }

            $rows = [];

            foreach ($section->items() as $item) {
                $rows[] = [
                    $item->outcome->value,
                    $item->reason->code ?? '',
                    $item->title ?? '',
                    $item->subtitle ?? '',
                    null === $item->entity ? '' : $item->entity->type.' #'.$item->entity->id,
                    implode('; ', array_map(static fn (ItemChange $change): string => \sprintf('%s: %s → %s', $change->field, self::short($change->before), self::short($change->after)), $item->changes ?? [])),
                ];
            }

            if ([] !== $rows) {
                $io->table(['Outcome', 'Reason', 'Title', 'Subtitle', 'Record', 'Changes'], $rows);
            }
        }
    }

    private static function short(?string $value): string
    {
        if (null === $value) {
            return '—';
        }

        $line = (string) preg_replace('/\s+/u', ' ', $value);

        return mb_strlen($line) > 40 ? mb_substr($line, 0, 39).'…' : $line;
    }
}
