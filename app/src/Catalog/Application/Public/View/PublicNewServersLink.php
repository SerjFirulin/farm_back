<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

/**
 * The openings page /games/{slug}/new-servers for links: servers in all its sections.
 */
final readonly class PublicNewServersLink
{
    public function __construct(
        public int $serversCount,
    ) {
    }
}
