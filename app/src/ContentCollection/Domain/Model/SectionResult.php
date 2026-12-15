<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

/**
 * What a section reports after it was executed.
 */
final readonly class SectionResult
{
    /**
     * @param list<CollectedItem>     $items
     * @param list<CollectionWarning> $warnings
     */
    private function __construct(
        public SectionStatus $status,
        public ?SectionReason $reason,
        public ?string $detail,
        public ?int $received,
        public array $items,
        public ?int $known,
        public array $warnings,
    ) {
        if (null !== $known && $known < 0) {
            throw new \InvalidArgumentException('The number of known records cannot be negative.');
        }
    }

    /**
     * @param int|null                $received number of records read from the source, null when the source was not read
     * @param list<CollectedItem>     $items
     * @param int|null                $known    records already handled for good in earlier runs, not listed in the items
     * @param list<CollectionWarning> $warnings
     */
    public static function ok(?int $received, array $items, ?int $known = null, array $warnings = []): self
    {
        return new self(SectionStatus::Ok, null, null, $received, $items, $known, $warnings);
    }

    /**
     * The section did not run because of a rule; nothing was written.
     *
     * @param list<CollectedItem>     $items
     * @param list<CollectionWarning> $warnings
     */
    public static function skipped(SectionReason $reason, ?string $detail = null, ?int $received = null, array $items = [], ?int $known = null, array $warnings = []): self
    {
        return new self(SectionStatus::Skipped, $reason, $detail, $received, $items, $known, $warnings);
    }

    /**
     * The source or the section failed. As a rule nothing of the section was written; a section that writes every record
     * separately (news) keeps what it wrote before the failure and reports it in the items.
     *
     * @param list<CollectedItem>     $items
     * @param list<CollectionWarning> $warnings
     */
    public static function failed(SectionReason $reason, ?string $detail = null, ?int $received = null, array $items = [], ?int $known = null, array $warnings = []): self
    {
        return new self(SectionStatus::Failed, $reason, $detail, $received, $items, $known, $warnings);
    }

    /**
     * Whether a record was put off because the limit of the section per run was reached ("limit"),
     * the sign of a possible flood (T-166, contract, "Пауза раздела").
     */
    public function exhaustedLimit(): bool
    {
        foreach ($this->items as $item) {
            if (ItemReason::LIMIT === $item->reason?->code) {
                return true;
            }
        }

        return false;
    }
}
