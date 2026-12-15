<?php

declare(strict_types=1);

namespace App\Catalog\Application\ContentCollection;

use App\Shared\Domain\LocalizedText;

/**
 * The current league or season card of a game as the sections of content collection see it (T-166, document analyst, 3.2, 4.1).
 */
final readonly class LeagueCard
{
    /**
     * @param string|null $openingDate Y-m-d
     * @param string|null $openingTime H:i, Moscow time
     */
    public function __construct(
        public int $serverId,
        public string $gameSlug,
        public ?string $openingDate,
        public ?string $openingTime,
        public ?LocalizedText $description,
    ) {
    }
}
