<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

/**
 * Rate group pages and the openings page of a game, for links to them. A game without these pages has no groups and null.
 */
final readonly class PublicLandingPages
{
    /**
     * @param list<PublicRateGroup> $rateGroups every group in page order, empty ones too
     */
    public function __construct(
        public array $rateGroups,
        public ?PublicNewServersLink $newServers,
    ) {
    }
}
