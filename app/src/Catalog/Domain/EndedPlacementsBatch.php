<?php

declare(strict_types=1);

namespace App\Catalog\Domain;

/**
 * Result of disabling one batch of placements whose term has ended.
 */
final readonly class EndedPlacementsBatch
{
    /**
     * @param list<int> $gameIds distinct games whose catalog changed
     */
    public function __construct(
        public int $disabled,
        public array $gameIds,
    ) {
    }
}
