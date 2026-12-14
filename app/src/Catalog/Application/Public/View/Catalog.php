<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

final readonly class Catalog
{
    /**
     * @param list<CatalogGroup> $groups in page order
     */
    public function __construct(
        public PublicGame $game,
        /** Visible servers of the game, whatever the group limits: 0 means the page shows the game description and news instead of the catalog. */
        public int $serversTotal,
        public array $groups,
    ) {
    }
}
