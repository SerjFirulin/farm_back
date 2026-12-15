<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Domain\Model\CollectionRunSection;
use App\ContentCollection\Domain\Model\SectionStatus;

final readonly class SectionSummaryView
{
    /**
     * @param list<WarningView> $warnings
     */
    public function __construct(
        public string $code,
        public string $name,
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
        return new self(
            $section->code(),
            $section->name(),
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
