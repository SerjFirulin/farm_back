<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Domain\Model\ItemChange;
use OpenApi\Attributes as OA;

/**
 * "Before → after" of one field (T-166, contract, 3.3). Values are plain text with line breaks, never HTML.
 */
final readonly class ItemChangeView
{
    public function __construct(
        #[OA\Property(enum: ['opening_date', 'opening_time', 'description_ru', 'description_en'])]
        public string $field,
        public string $label,
        public ?string $before,
        public ?string $after,
    ) {
    }

    public static function fromChange(ItemChange $change): self
    {
        return new self($change->field, $change->label, $change->before, $change->after);
    }
}
