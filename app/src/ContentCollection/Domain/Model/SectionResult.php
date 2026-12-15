<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * What a section reports after it was executed.
 */
final readonly class SectionResult
{
    /**
     * @param list<CollectedItem> $items
     */
    private function __construct(
        public SectionStatus $status,
        public ?SectionReason $reason,
        public ?string $detail,
        public ?int $received,
        public array $items,
    ) {
    }

    /**
     * @param int|null            $received number of records read from the source, null when the source was not read
     * @param list<CollectedItem> $items
     */
    public static function ok(?int $received, array $items): self
    {
        return new self(SectionStatus::Ok, null, null, $received, $items);
    }

    /**
     * The section did not run because of a rule; nothing was written.
     *
     * @param list<CollectedItem> $items
     */
    public static function skipped(SectionReason $reason, ?string $detail = null, ?int $received = null, array $items = []): self
    {
        return new self(SectionStatus::Skipped, $reason, $detail, $received, $items);
    }

    /**
     * The source or the section failed; nothing of the section was written.
     *
     * @param list<CollectedItem> $items
     */
    public static function failed(SectionReason $reason, ?string $detail = null, ?int $received = null, array $items = []): self
    {
        return new self(SectionStatus::Failed, $reason, $detail, $received, $items);
    }
}
