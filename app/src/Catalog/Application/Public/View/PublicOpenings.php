<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

/**
 * Servers of the openings page by section for the Moscow date "today" (Y-m-d).
 */
final readonly class PublicOpenings
{
    /**
     * @param list<PublicOpeningSection> $sections all four in page order
     */
    public function __construct(
        public string $today,
        public int $serversCount,
        public array $sections,
    ) {
    }
}
