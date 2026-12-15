<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Application\CollectionState;
use App\ContentCollection\Application\SectionState;

final readonly class CollectionStateView
{
    /**
     * @param list<SectionStateView> $sections
     */
    public function __construct(
        public bool $enabled,
        public ScheduleView $schedule,
        public ?\DateTimeImmutable $nextRunAt,
        public ?RunningRunView $runningRun,
        public AiStateView $ai,
        public array $sections,
    ) {
    }

    public static function fromState(CollectionState $state): self
    {
        return new self(
            $state->enabled,
            new ScheduleView(),
            $state->nextRunAt,
            null === $state->runningRun ? null : RunningRunView::fromRun($state->runningRun),
            AiStateView::fromState($state->ai),
            array_map(static fn (SectionState $section): SectionStateView => SectionStateView::fromState($section), $state->sections),
        );
    }
}
