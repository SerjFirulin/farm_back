<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Domain\Model\CollectionRun;
use App\ContentCollection\Domain\Model\CollectionRunSection;
use App\ContentCollection\Domain\Model\RunStatus;
use App\ContentCollection\Domain\Model\RunTrigger;

/**
 * A run in the list, with short results of its sections.
 */
final readonly class RunView
{
    /**
     * @param list<SectionSummaryView> $sections
     */
    public function __construct(
        public int $id,
        public \DateTimeImmutable $startedAt,
        public ?\DateTimeImmutable $finishedAt,
        public ?int $durationSeconds,
        public RunTrigger $trigger,
        public bool $dryRun,
        public RunStatus $status,
        public ?string $reason,
        public ?string $reasonText,
        public ?int $blockingRunId,
        public int $added,
        public int $changed,
        public int $skipped,
        public array $sections,
    ) {
    }

    public static function fromRun(CollectionRun $run): self
    {
        return new self(
            $run->id(),
            $run->startedAt(),
            $run->finishedAt(),
            self::duration($run),
            $run->trigger(),
            $run->isDryRun(),
            $run->status(),
            $run->reason()?->value,
            $run->reason()?->text($run->blockingRunId()),
            $run->blockingRunId(),
            $run->added(),
            $run->changed(),
            $run->skipped(),
            array_map(static fn (CollectionRunSection $section): SectionSummaryView => SectionSummaryView::fromSection($section), $run->sections()),
        );
    }

    public static function duration(CollectionRun $run): ?int
    {
        $finishedAt = $run->finishedAt();

        if (null === $finishedAt) {
            return null;
        }

        return max(0, $finishedAt->getTimestamp() - $run->startedAt()->getTimestamp());
    }
}
