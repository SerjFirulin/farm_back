<?php

declare(strict_types=1);

namespace App\Catalog\Application\SeasonCard;

use App\Shared\Domain\LocalizedText;

/**
 * New opening moment (Moscow time) and, optionally, new description of the season card of one game.
 */
final readonly class SeasonCardChange
{
    public function __construct(
        public string $gameSlug,
        public string $groupCode,
        /** Y-m-d */
        public string $openingDate,
        /** H:i, Moscow time */
        public string $openingTime,
        /** Null keeps the current description. */
        public ?LocalizedText $description,
    ) {
    }
}
