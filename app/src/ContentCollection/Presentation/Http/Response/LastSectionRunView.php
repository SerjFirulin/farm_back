<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Domain\Model\CollectionRunSection;
use App\ContentCollection\Domain\Model\SectionStatus;

/**
 * The newest finished run in which the section was executed; status and reason are those of the section.
 */
final readonly class LastSectionRunView
{
    /**
     * @param list<WarningView> $warnings
     */
    public function __construct(
        public int $runId,
        public \DateTimeImmutable $startedAt,
        public ?\DateTimeImmutable $finishedAt,
        public SectionStatus $status,
        public ?string $reason,
        public ?string $reasonText,
        public int $added,
        public int $changed,
        public int $skipped,
        public ?int $received,
        public array $warnings,
    ) {
    }

    public static function fromSection(CollectionRunSection $section): self
    {
        $run = $section->run();

        return new self(
            $run->id(),
            $run->startedAt(),
            $run->finishedAt(),
            $section->status(),
            $section->reason()?->code,
            $section->reason()?->text,
            $section->added(),
            $section->changed(),
            $section->skipped(),
            $section->received(),
            WarningView::list($section->warnings()),
        );
    }
}
