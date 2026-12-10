<?php

declare(strict_types=1);

namespace App\Catalog\Application\Public\View;

/**
 * A chronicle for links to its page /games/{slug}/{code}.
 */
final readonly class PublicChronicle
{
    public function __construct(
        public string $code,
        public string $name,
        public int $serversCount,
    ) {
    }
}
