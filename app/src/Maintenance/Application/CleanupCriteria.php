<?php

declare(strict_types=1);

namespace App\Maintenance\Application;

/**
 * What counts as test data: records created before $before (any timezone, compared as an instant)
 * that do not belong to one of the kept games.
 */
final readonly class CleanupCriteria
{
    /**
     * @param non-empty-list<string> $keptGameSlugs
     */
    public function __construct(
        public \DateTimeImmutable $before,
        public array $keptGameSlugs,
    ) {
    }
}
