<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Application\SectionState;

final readonly class SectionStateView
{
    public function __construct(
        public string $code,
        public string $name,
        public string $source,
        public int $position,
        public bool $enabled,
        public ?int $limitPerRun,
        public ?\DateTimeImmutable $nextRunAt,
        public ?SectionPauseView $paused,
        public ?SectionNoticeView $notice,
        public ?LastSectionRunView $lastRun,
    ) {
    }

    public static function fromState(SectionState $state): self
    {
        return new self(
            $state->section->code(),
            $state->section->name(),
            $state->section->source(),
            $state->section->position(),
            $state->enabled,
            $state->section->limitPerRun(),
            $state->nextRunAt,
            null === $state->paused ? null : SectionPauseView::fromSwitch($state->paused),
            null === $state->notice ? null : SectionNoticeView::fromNotice($state->notice),
            null === $state->lastRun ? null : LastSectionRunView::fromSection($state->lastRun),
        );
    }
}
