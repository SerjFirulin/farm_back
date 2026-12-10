<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

/**
 * A server in a catalog group with the type and position of its placement in that group.
 */
final readonly class CatalogEntry
{
    public function __construct(
        public string $placementType,
        public ?int $position,
        public PublicServer $server,
    ) {
    }
}
