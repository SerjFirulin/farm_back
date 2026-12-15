<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

/**
 * One run of content collection: by the schedule or by the console command, real or dry.
 * At most one run is "running" at a time; the database enforces it with a partial unique index.
 */
class CollectionRun
{
    /** A run older than this is treated as dead: its process was stopped or the container restarted. */
    public const string ABANDON_AFTER = 'PT30M';

    /** Sections that did not start within this time from the run start fail with "time_budget". */
    public const string TIME_BUDGET = 'PT10M';

    private ?int $id = null;

    private ?\DateTimeImmutable $finishedAt = null;

    private RunStatus $status;

    private ?RunReason $reason = null;

    private ?int $blockingRunId = null;

    /** @var Collection<int, CollectionRunSection> */
    private Collection $sections;

    private function __construct(
        private \DateTimeImmutable $startedAt,
        private RunTrigger $trigger,
        private bool $dryRun,
    ) {
        $this->status = RunStatus::Running;
        $this->sections = new ArrayCollection();
    }

    /**
     * @param list<array{code: string, name: string, enabled: bool, disabled_reason?: SectionReason}> $sections in the order of execution
     */
    public static function start(RunTrigger $trigger, bool $dryRun, \DateTimeImmutable $now, array $sections): self
    {
        $run = new self($now, $trigger, $dryRun);

        foreach ($sections as $position => $section) {
            $run->sections->add(new CollectionRunSection($run, $position + 1, $section['code'], $section['name'], $section['enabled'], $section['disabled_reason'] ?? null));
        }

        return $run;
    }

    /**
     * A run that executed nothing.
     */
    public static function skip(RunTrigger $trigger, bool $dryRun, \DateTimeImmutable $now, RunReason $reason, ?int $blockingRunId = null): self
    {
        $run = new self($now, $trigger, $dryRun);
        $run->status = RunStatus::Skipped;
        $run->reason = $reason;
        $run->blockingRunId = RunReason::AlreadyRunning === $reason ? $blockingRunId : null;
        $run->finishedAt = $now;

        return $run;
    }

    public function section(string $code): CollectionRunSection
    {
        foreach ($this->sections as $section) {
            if ($section->code() === $code) {
                return $section;
            }
        }

        throw new \LogicException(\sprintf('Run has no section "%s".', $code));
    }

    /**
     * Sets the result from the section outcomes: "failed" when every executed section failed,
     * "partial" when only some did, otherwise "ok".
     */
    public function finish(\DateTimeImmutable $now): void
    {
        $this->assertRunning();

        foreach ($this->sections as $section) {
            if ($section->status()->isOpen()) {
                throw new \LogicException(\sprintf('Section "%s" is not finished.', $section->code()));
            }
        }

        $executed = $this->sections->filter(static fn (CollectionRunSection $section): bool => $section->status()->isExecuted())->count();
        $failed = $this->sections->filter(static fn (CollectionRunSection $section): bool => SectionStatus::Failed === $section->status())->count();

        $this->status = match (true) {
            $failed > 0 && $failed === $executed => RunStatus::Failed,
            $failed > 0 => RunStatus::Partial,
            default => RunStatus::Ok,
        };
        $this->finishedAt = $now;
    }

    /**
     * The run itself crashed; unfinished sections fail with an internal error.
     */
    public function failInternally(\DateTimeImmutable $now): void
    {
        $this->assertRunning();
        $this->closeOpenSections(SectionReason::internalError(), $now);
        $this->status = RunStatus::Failed;
        $this->reason = RunReason::InternalError;
        $this->finishedAt = $now;
    }

    /**
     * The run did not finish in time; what its sections already wrote stays.
     */
    public function abandon(): void
    {
        $this->assertRunning();
        $this->closeOpenSections(SectionReason::runAbandoned(), null);
        $this->status = RunStatus::Abandoned;
        $this->reason = RunReason::Abandoned;
    }

    public function id(): int
    {
        return $this->id ?? throw new \LogicException('Run is not saved yet.');
    }

    public function startedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function finishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function trigger(): RunTrigger
    {
        return $this->trigger;
    }

    public function isDryRun(): bool
    {
        return $this->dryRun;
    }

    public function status(): RunStatus
    {
        return $this->status;
    }

    public function reason(): ?RunReason
    {
        return $this->reason;
    }

    public function blockingRunId(): ?int
    {
        return $this->blockingRunId;
    }

    /**
     * @return list<CollectionRunSection> in the order of execution
     */
    public function sections(): array
    {
        $sections = $this->sections->toArray();
        usort($sections, static fn (CollectionRunSection $a, CollectionRunSection $b): int => $a->position() <=> $b->position());

        return $sections;
    }

    public function added(): int
    {
        return array_sum(array_map(static fn (CollectionRunSection $section): int => $section->added(), $this->sections->toArray()));
    }

    public function changed(): int
    {
        return array_sum(array_map(static fn (CollectionRunSection $section): int => $section->changed(), $this->sections->toArray()));
    }

    public function skipped(): int
    {
        return array_sum(array_map(static fn (CollectionRunSection $section): int => $section->skipped(), $this->sections->toArray()));
    }

    private function closeOpenSections(SectionReason $reason, ?\DateTimeImmutable $now): void
    {
        foreach ($this->sections as $section) {
            if ($section->status()->isOpen()) {
                $section->fail($reason, null, $now);
            }
        }
    }

    private function assertRunning(): void
    {
        if (RunStatus::Running !== $this->status) {
            throw new \LogicException(\sprintf('Run is %s, not running.', $this->status->value));
        }
    }
}
