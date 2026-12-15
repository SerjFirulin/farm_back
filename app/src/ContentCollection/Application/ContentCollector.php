<?php

declare(strict_types=1);

namespace App\ContentCollection\Application;

use App\ContentCollection\Application\Section\CollectionSection;
use App\ContentCollection\Application\Section\CollectionSections;
use App\ContentCollection\Application\Section\SectionContext;
use App\ContentCollection\Domain\CollectionRunRepository;
use App\ContentCollection\Domain\Model\CollectionRun;
use App\ContentCollection\Domain\Model\CollectionWarning;
use App\ContentCollection\Domain\Model\RunReason;
use App\ContentCollection\Domain\Model\RunStatus;
use App\ContentCollection\Domain\Model\RunTrigger;
use App\ContentCollection\Domain\Model\SectionReason;
use App\ContentCollection\Domain\Model\SectionResult;
use App\ContentCollection\Domain\Model\SectionStatus;
use App\Shared\Application\Transaction\TransactionManager;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * One run of content collection: the same for the schedule and the console command.
 *
 * - The start is serialized by a database lock: while a run is going, another start is recorded as skipped.
 * - A run still "running" after 30 minutes is marked abandoned by the next start and no longer blocks.
 * - Enabled sections run one after another; a failed section does not stop the others.
 * - A section that did not start within 10 minutes from the run start fails with "time_budget".
 * - A section whose limit per run was reached in 3 executed (not dry, not skipped) runs in a row switches itself off;
 *   later runs record it as disabled with "flood_suspected" until it is switched on (T-166, Р2).
 */
final readonly class ContentCollector
{
    public function __construct(
        private CollectionSections $sections,
        private CollectionSwitches $switches,
        private CollectionRunRepository $runs,
        private TransactionManager $transactions,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.content_collection')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<string>|null $sectionCodes only these sections (in the order of the registry); null — all
     *
     * @throws \App\Shared\Application\Exception\NotFound when a section code is unknown
     */
    public function collect(RunTrigger $trigger, bool $dryRun, ?array $sectionCodes = null): CollectionRun
    {
        $selected = $this->select($sectionCodes);
        $run = $this->transactions->transactional(fn (): CollectionRun => $this->begin($trigger, $dryRun, $selected));

        if (RunStatus::Running !== $run->status()) {
            $this->logger->info('Content collection run {run} skipped: {reason}.', ['run' => $run->id(), 'reason' => $run->reason()?->value]);

            return $run;
        }

        $this->logger->info('Content collection run {run} started ({trigger}{dry}).', [
            'run' => $run->id(),
            'trigger' => $trigger->value,
            'dry' => $dryRun ? ', dry run' : '',
        ]);

        $deadline = $run->startedAt()->add(new \DateInterval(CollectionRun::TIME_BUDGET));

        try {
            foreach ($selected as $section) {
                $run = $this->runSection($run, $section, new SectionContext($dryRun, $deadline, $run->id()));
            }

            $run->finish($this->clock->now());
            $this->runs->save($run);
        } catch (\Throwable $exception) {
            // The run cannot go on (for example, its record could not be written); keep a failed result if possible.
            $this->logger->error('Content collection run {run} crashed.', ['run' => $run->id(), 'exception' => $exception]);
            $run = $this->runs->reload($run);
            $run->failInternally($this->clock->now());
            $this->runs->save($run);

            return $run;
        }

        $this->logger->info('Content collection run {run} finished: {status}, added {added}, skipped {skipped}.', [
            'run' => $run->id(),
            'status' => $run->status()->value,
            'added' => $run->added(),
            'skipped' => $run->skipped(),
        ]);

        return $run;
    }

    /**
     * @param list<CollectionSection> $selected
     */
    private function begin(RunTrigger $trigger, bool $dryRun, array $selected): CollectionRun
    {
        $this->runs->lockRunStarts();
        $now = $this->clock->now();

        foreach ($this->runs->findRunningStartedBefore($now->sub(new \DateInterval(CollectionRun::ABANDON_AFTER))) as $stale) {
            $stale->abandon();
            $this->runs->save($stale);
            $this->logger->warning('Content collection run {run} abandoned: not finished within 30 minutes.', ['run' => $stale->id()]);
        }

        if (!$this->switches->isCollectionEnabled()) {
            return $this->saved(CollectionRun::skip($trigger, $dryRun, $now, RunReason::CollectionDisabled));
        }

        $running = $this->runs->findRunning();

        if (null !== $running) {
            return $this->saved(CollectionRun::skip($trigger, $dryRun, $now, RunReason::AlreadyRunning, $running->id()));
        }

        $sections = array_map(fn (CollectionSection $section): array => [
            'code' => $section->code(),
            'name' => $section->name(),
            'enabled' => $this->switches->isSectionEnabled($section->code()),
            ...(null === $this->switches->pausedSection($section->code()) ? [] : ['disabled_reason' => SectionReason::floodSuspected()]),
        ], $selected);

        if ([] === array_filter($sections, static fn (array $section): bool => $section['enabled'])) {
            return $this->saved(CollectionRun::skip($trigger, $dryRun, $now, RunReason::AllSectionsDisabled));
        }

        return $this->saved(CollectionRun::start($trigger, $dryRun, $now, $sections));
    }

    private function runSection(CollectionRun $run, CollectionSection $section, SectionContext $context): CollectionRun
    {
        $record = $run->section($section->code());

        if (SectionStatus::Disabled === $record->status()) {
            return $run;
        }

        $now = $this->clock->now();

        if ($now >= $context->deadline) {
            $record->fail(SectionReason::timeBudget(), null, $now);
            $this->runs->save($run);
            $this->logger->warning('Content collection run {run}: section {section} skipped, the time budget is over.', ['run' => $run->id(), 'section' => $section->code()]);

            return $run;
        }

        $record->start($now);
        $this->runs->save($run);

        try {
            $result = $section->collect($context);
        } catch (\Throwable $exception) {
            // A section must report source failures itself; anything thrown is a defect that must not stop other sections.
            $this->logger->error('Content collection run {run}: section {section} crashed.', ['run' => $run->id(), 'section' => $section->code(), 'exception' => $exception]);
            $run = $this->runs->reload($run);
            $result = SectionResult::failed(SectionReason::internalError());
        }

        // After a crash the run was reloaded: the section is another object than the one started above.
        $finished = $run->section($section->code());
        $finished->finish($result, $this->clock->now());
        $counted = !$context->dryRun && \in_array($result->status, [SectionStatus::Ok, SectionStatus::Failed], true);

        if ($counted && $this->switches->countSectionRun($section->code(), $result->exhaustedLimit(), $run->id())) {
            $finished->addWarning(CollectionWarning::floodSuspected());
        }

        $this->runs->save($run);

        if (SectionStatus::Failed === $result->status) {
            $this->logger->warning('Content collection run {run}: section {section} failed: {reason}. {detail}', [
                'run' => $run->id(),
                'section' => $section->code(),
                'reason' => $result->reason?->code,
                'detail' => $result->detail,
            ]);
        }

        return $run;
    }

    /**
     * @param list<string>|null $codes
     *
     * @return list<CollectionSection>
     */
    private function select(?array $codes): array
    {
        if (null === $codes) {
            return $this->sections->all();
        }

        foreach ($codes as $code) {
            $this->sections->get($code);
        }

        return array_values(array_filter($this->sections->all(), static fn (CollectionSection $section): bool => \in_array($section->code(), $codes, true)));
    }

    private function saved(CollectionRun $run): CollectionRun
    {
        $this->runs->save($run);

        return $run;
    }
}
