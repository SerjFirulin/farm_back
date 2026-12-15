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
            null === $state->lastRun ? null : LastSectionRunView::fromSection($state->lastRun),
        );
    }
}
