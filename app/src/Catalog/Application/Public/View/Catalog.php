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
        /** Visible servers of the game, whatever the group limits: 0 means the page shows an empty server section (a game with servers of the community, T-136) or the game description and news (a news game) instead of the catalog. */
        public int $serversTotal,
        public array $groups,
    ) {
    }
}
