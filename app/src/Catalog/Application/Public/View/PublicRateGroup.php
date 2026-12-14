<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

/**
 * A rate group for links to its page /games/{slug}/rates/{code}; the name is short, for breadcrumbs and links.
 */
final readonly class PublicRateGroup
{
    public function __construct(
        public string $code,
        public string $name,
        public int $serversCount,
    ) {
    }
}
