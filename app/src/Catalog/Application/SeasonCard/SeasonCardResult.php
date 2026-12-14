<?php

declare(strict_types=1);

namespace App\Catalog\Application\SeasonCard;

final readonly class SeasonCardResult
{
    /**
     * @param list<SeasonCardWarning> $warnings
     */
    public function __construct(
        public string $gameSlug,
        public string $groupCode,
        public int $serverId,
        public SeasonCardOutcome $outcome,
        public SeasonCardState $before,
        public SeasonCardState $after,
        public array $warnings,
    ) {
    }
}
