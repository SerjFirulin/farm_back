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
        public array $groups,
    ) {
    }
}
