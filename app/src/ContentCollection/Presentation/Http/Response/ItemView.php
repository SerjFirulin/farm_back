<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Domain\Model\CollectedItem;
use App\ContentCollection\Domain\Model\ItemOutcome;
use OpenApi\Attributes as OA;

/**
 * A source record considered by a section. Texts come from the source and the AI service: show them as plain text.
 */
final readonly class ItemView
{
    /**
     * @param list<ItemChangeView>|null $changes
     * @param list<WarningView>         $warnings
     */
    public function __construct(
        public ItemOutcome $outcome,
        #[OA\Property(description: 'Label of the outcome, for example "Опубликована", "Изменена", "Пропущена"; the tone is taken by "outcome"')]
        public string $outcomeText,
        public ?string $reason,
        public ?string $reasonText,
        public ?string $title,
        public ?string $subtitle,
        public ?string $sourceUrl,
        #[OA\Property(description: 'Publication time at the source')]
        public ?\DateTimeImmutable $sourcePublishedAt,
        public ?EntityView $entity,
        #[OA\Property(description: 'Explanation of the AI service: plain text only')]
        public ?string $note,
        #[OA\Property(description: 'Requests to the AI service about this record, previous runs included (0–2)')]
        public ?int $attempts,
        #[OA\Property(description: 'Whether a skipped record will be considered again')]
        public ?bool $willRetry,
        #[OA\Property(description: 'Code of the failed check with "ai_invalid_answer"')]
        public ?string $check,
        public ?array $changes,
        public array $warnings,
    ) {
    }

    public static function fromItem(CollectedItem $item): self
    {
        return new self(
            $item->outcome,
            $item->outcomeText,
            $item->reason?->code,
            $item->reason?->text,
            $item->title,
            $item->subtitle,
            $item->sourceUrl,
            $item->sourcePublishedAt,
            null === $item->entity ? null : EntityView::fromRef($item->entity),
            $item->note,
            $item->attempts,
            $item->willRetry,
            $item->check,
            null === $item->changes ? null : array_map(ItemChangeView::fromChange(...), $item->changes),
            WarningView::list($item->warnings),
        );
    }
}
