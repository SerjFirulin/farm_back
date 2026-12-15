<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Domain\Model\CollectedItem;
use App\ContentCollection\Domain\Model\ItemOutcome;

/**
 * A source record considered by a section. Texts come from the source: show them as plain text.
 */
final readonly class ItemView
{
    public function __construct(
        public ItemOutcome $outcome,
        public ?string $reason,
        public ?string $reasonText,
        public ?string $title,
        public ?string $subtitle,
        public ?string $sourceUrl,
        public ?EntityView $entity,
    ) {
    }

    public static function fromItem(CollectedItem $item): self
    {
        return new self(
            $item->outcome,
            $item->reason?->code,
            $item->reason?->text,
            $item->title,
            $item->subtitle,
            $item->sourceUrl,
            null === $item->entity ? null : new EntityView($item->entity->type, $item->entity->id, $item->entity->adminPath),
        );
    }
}
