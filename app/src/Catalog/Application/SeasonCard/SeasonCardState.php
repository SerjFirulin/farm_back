<?php

declare(strict_types=1);

namespace App\Catalog\Application\SeasonCard;

use App\Shared\Domain\LocalizedText;

/**
 * The fields of a season card that "app:season-card:update" may change.
 */
final readonly class SeasonCardState
{
    public function __construct(
        /** Y-m-d */
        public ?string $openingDate,
        /** H:i, Moscow time */
        public ?string $openingTime,
        public ?LocalizedText $description,
    ) {
    }

    public function equals(self $other): bool
    {
        return $this->openingDate === $other->openingDate
            && $this->openingTime === $other->openingTime
            && $this->description?->toArray() === $other->description?->toArray();
    }
}
