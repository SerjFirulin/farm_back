<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Domain\Model\CollectedItem;
use App\ContentCollection\Domain\Model\CollectionRunSection;
use App\ContentCollection\Domain\Model\SectionStatus;
use OpenApi\Attributes as OA;

final readonly class SectionDetailsView
{
    /**
     * @param \ArrayObject<string, int> $skippedByReason item reason code => number of skipped items; an object even when empty
     * @param list<WarningView>         $warnings
     * @param list<ItemView>            $items           in the order of the source
     */
    public function __construct(
        public string $code,
        public string $name,
        public SectionStatus $status,
        public ?string $reason,
        public ?string $reasonText,
        public ?string $detail,
        public ?\DateTimeImmutable $startedAt,
        public ?\DateTimeImmutable $finishedAt,
        public ?int $received,
        #[OA\Property(description: 'Records within the window already handled for good earlier: not listed in the items; null for sections without the journal')]
        public ?int $known,
        public int $added,
        public int $changed,
        public int $skipped,
        #[OA\Property(type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'integer'), example: ['already_in_catalog' => 96])]
        public \ArrayObject $skippedByReason,
        public array $warnings,
        public array $items,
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
            $section->detail(),
            $section->startedAt(),
            $section->finishedAt(),
            $section->received(),
            $section->known(),
            $section->added(),
            $section->changed(),
            $section->skipped(),
            new \ArrayObject($section->skippedByReason()),
            WarningView::list($section->warnings()),
            array_map(static fn (CollectedItem $item): ItemView => ItemView::fromItem($item), $section->items()),
        );
    }
}
